// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Sends a heartbeat while the activity page is open, so the server can credit time on the page.
 *
 * The page sends its session token and a sequence number; the server decides how much time to credit. For a
 * YouTube or Vimeo player, each heartbeat also carries the ranges of the video played since the previous one
 * (mod_trackedvideo/playback), and the server credits them within what the time on the page allows.
 *
 * The page also measures how many seconds since its previous heartbeat counted, and sends that. For a YouTube or
 * Vimeo video the player is the evidence: time counts while the video plays. If the player cannot be read (its
 * script is blocked, say), the page falls back to counting the time it is open, sends those seconds as fallback,
 * and the server credits them while the site allows the fallback and records them otherwise. With the site's rule,
 * nothing counts while the page is hidden. The server credits no more than the page says, nor more than its own
 * clock allows; that clock also bounds the playback reported.
 *
 * Heartbeats go about every 15 seconds, with a little jitter so many pages opened together spread out, and at once
 * when the video pauses or the page is hidden. A heartbeat that fails is retried with growing waits (up to a minute)
 * and its ranges and counted time go with the next one; the page says when progress cannot be saved and when saving
 * works again, and when the player cannot report the learner's viewing.
 *
 * @module     mod_trackedvideo/tracker
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import {getString} from 'core/str';
import {watch} from 'mod_trackedvideo/playback';

/** @type {number} Course module id. */
let cmid = 0;
/** @type {?string} Session token, null until a session has started. */
let token = null;
/** @type {number} Last sequence number sent. */
let seq = 0;
/** @type {?number} Timeout id of the next heartbeat. */
let timer = null;
/** @type {boolean} Whether the page is sending heartbeats (false once it has gone away). */
let running = false;
/** @type {number} Heartbeats in a row that could not be sent. */
let failures = 0;
/** @type {number} Revision of the video this page shows: a session is refused once the video has been replaced. */
let revision = 1;
/** @type {string} The save status shown: '' (none), 'failed', 'resumed', 'noplayer' or 'replaced'. */
let syncshown = '';
/** @type {number} Milliseconds between heartbeats. */
let intervalms = 15000;
/** @type {boolean} Whether a request is in flight. */
let busy = false;
/** @type {?boolean} Whether the requirement was met at the last update. */
let wasmet = null;
/** @type {?number} Minutes shown at the last update. */
let shownminutes = null;
/** @type {?number} Watched percentage shown at the last update. */
let shownpercent = null;
/** @type {?Object} Playback recorder, null when the video does not report playback. */
let recorder = null;
/** @type {{visibleonly: boolean, fallback: boolean}} The site's counting rules. */
let rules = {visibleonly: false, fallback: true};
/**
 * @type {string} The player: 'none' (the host does not report playback), 'loading', 'ready', or 'failed' (it
 *     cannot be read: the page time is the fallback).
 */
let player = 'none';
/** @type {number} Milliseconds that counted since the last heartbeat was sent. */
let activems = 0;
/** @type {number} Of those, milliseconds counted from the page because the player could not be read. */
let fallbackms = 0;
/** @type {number} Time of the last sample. */
let sampledat = Date.now();
/** @type {string} What the page was counting at the last sample: '' (nothing), 'evidence' or 'fallback'. */
let counting = '';

/** @type {number} Milliseconds between samples of whether the page is counting. */
const SAMPLE_MS = 1000;

/** @type {number} Longest wait between attempts while heartbeats fail. */
const MAX_BACKOFF_MS = 60000;

/** @type {number} Share of the interval added or taken at random, so pages opened together spread out. */
const JITTER = 0.1;

/** @type {number} Milliseconds the "saved again" message stays. */
const RESUMED_MS = 8000;

/** @type {number} Milliseconds after which a request counts as failed, so a hung request cannot stop the heartbeat. */
const REQUEST_TIMEOUT = 20000;

/**
 * Call one external function, as a native promise that fails after REQUEST_TIMEOUT.
 *
 * @param {string} methodname Function name.
 * @param {Object} args Arguments.
 * @returns {Promise}
 */
const call = (methodname, args) => Promise.race([
    Promise.resolve(Ajax.call([{methodname, args}])[0]),
    new Promise((resolve, reject) => {
        window.setTimeout(() => reject(new Error('timeout')), REQUEST_TIMEOUT);
    }),
]);

/**
 * What counts now: 'evidence' (the page time of a host without playback reports, or a YouTube or Vimeo video
 * playing), 'fallback' (the player cannot be read, so the page time is sent as fallback seconds) or '' (nothing).
 *
 * @returns {string}
 */
const countsNow = () => {
    if (rules.visibleonly && document.hidden) {
        return '';
    }
    switch (player) {
        case 'ready':
            return recorder.playing() ? 'evidence' : '';
        case 'failed':
            // Sent either way: the server credits it only while the site allows the fallback, and records it otherwise.
            return 'fallback';
        case 'loading':
            // The player's script is still loading: nothing is known yet.
            return '';
        default:
            return 'evidence';
    }
};

/**
 * Add the time since the last sample if the page was counting through it, then note what it counts now.
 */
const sample = () => {
    const now = Date.now();
    const elapsed = Math.max(0, now - sampledat);
    if (counting) {
        activems += elapsed;
    }
    if (counting === 'fallback') {
        fallbackms += elapsed;
    }
    sampledat = now;
    const was = counting;
    counting = countsNow();
    if (was === 'evidence' && counting === '' && player === 'ready') {
        // The video paused or ended: send what was played now rather than at the next heartbeat.
        flush();
    }
};

/**
 * Take the whole seconds that counted, and of those the fallback seconds, keeping the remainders.
 *
 * @returns {{activeseconds: number, fallbackseconds: number}}
 */
const takeCounted = () => {
    sample();
    const activeseconds = Math.floor(activems / 1000);
    const fallbackseconds = Math.min(activeseconds, Math.floor(fallbackms / 1000));
    activems -= activeseconds * 1000;
    fallbackms = Math.max(0, fallbackms - fallbackseconds * 1000);
    return {activeseconds, fallbackseconds};
};

/**
 * Put back counted seconds that could not be sent.
 *
 * @param {{activeseconds: number, fallbackseconds: number}} counted
 */
const restoreCounted = (counted) => {
    activems += counted.activeseconds * 1000;
    fallbackms += counted.fallbackseconds * 1000;
};

/**
 * A position as m:ss, or h:mm:ss from an hour (as the server's playback::format_time()).
 *
 * @param {number} seconds
 * @returns {string}
 */
const formatTime = (seconds) => {
    const total = Math.max(0, Math.floor(seconds));
    const hours = Math.floor(total / 3600);
    const minutes = Math.floor((total % 3600) / 60);
    const secs = String(total % 60).padStart(2, '0');
    return hours > 0 ? `${hours}:${String(minutes).padStart(2, '0')}:${secs}` : `${minutes}:${secs}`;
};

/**
 * Show a save status: 'failed' (progress could not be saved), 'resumed' (saved again, shown for a while), 'noplayer'
 * (the player cannot report viewing), 'replaced' (the page shows a video that was replaced) or '' (nothing to say). A
 * failure outranks the player message.
 *
 * @param {string} status
 */
const showSync = async(status) => {
    if (syncshown === 'replaced') {
        // Final: only a reload changes it.
        return;
    }
    if (status === '' && player === 'failed') {
        status = 'noplayer';
    }
    if (status === syncshown) {
        return;
    }
    syncshown = status;
    const region = document.querySelector('[data-region="mod-trackedvideo"] [data-region="syncstatus"]');
    if (!region) {
        return;
    }
    const keys = {
        failed: 'syncfailed',
        resumed: 'syncresumed',
        replaced: 'videoreplaced',
        noplayer: rules.fallback ? 'playerunavailablefallback' : 'playerunavailable',
    };
    region.textContent = status ? await getString(keys[status], 'mod_trackedvideo') : '';
    region.classList.toggle('text-danger', ['failed', 'noplayer', 'replaced'].includes(status));
    if (status === 'resumed') {
        window.setTimeout(() => {
            if (syncshown === 'resumed') {
                showSync('');
            }
        }, RESUMED_MS);
    }
};

/**
 * Note whether the last attempt to save worked.
 *
 * @param {boolean} saved
 */
const noteSaved = (saved) => {
    if (saved) {
        if (failures > 0) {
            showSync('resumed');
        }
        failures = 0;
    } else {
        failures += 1;
        showSync('failed');
    }
};

/**
 * Show the credited time and the status.
 *
 * @param {Object} result Progress fields of a response.
 */
const update = async(result) => {
    const root = document.querySelector('[data-region="mod-trackedvideo"]');
    if (!root) {
        return;
    }
    const minutes = Math.floor(result.totalseconds / 60);
    const required = Math.ceil(result.requiredseconds / 60);
    const text = root.querySelector('[data-region="progresstext"]');
    if (text && minutes !== shownminutes) {
        text.textContent = await getString('progresstext', 'mod_trackedvideo', {minutes, required});
        shownminutes = minutes;
    }
    const watched = root.querySelector('[data-region="watchedtext"]');
    if (watched && result.tracksplayback && result.watchedpercent !== shownpercent) {
        watched.textContent = await getString('watchedtext', 'mod_trackedvideo', result.watchedpercent);
        shownpercent = result.watchedpercent;
        const bar = root.querySelector('[data-region="watchedbar"]');
        if (bar) {
            bar.setAttribute('aria-valuenow', String(result.watchedpercent));
            const fill = bar.querySelector('.progress-bar');
            if (fill) {
                fill.style.width = result.watchedpercent + '%';
            }
        }
    }
    await updatePlayed(root, result);
    if (result.complete !== wasmet) {
        const status = root.querySelector('[data-region="status"]');
        if (status) {
            status.textContent = await getString(result.complete ? 'statuscomplete' : 'statusincomplete', 'mod_trackedvideo');
        }
        const announce = root.querySelector('[data-region="announce"]');
        if (announce && result.complete && wasmet === false) {
            announce.textContent = await getString('requirementmet', 'mod_trackedvideo');
        }
        wasmet = result.complete;
    }
};

/**
 * Show the time played and what the watched-percentage rule still needs.
 *
 * @param {HTMLElement} root The activity's region.
 * @param {Object} result Progress fields of a response.
 */
const updatePlayed = async(root, result) => {
    if (!result.tracksplayback) {
        return;
    }
    const time = root.querySelector('[data-region="watchedtime"]');
    if (time && result.lengthseconds > 0) {
        time.textContent = await getString('watchedtime', 'mod_trackedvideo', {
            watched: formatTime(Math.min(result.watchedseconds, result.lengthseconds)),
            length: formatTime(result.lengthseconds),
        });
        time.hidden = false;
    }
    const requirement = root.querySelector('[data-region="watchrequirement"]');
    if (requirement && result.watchrequired > 0) {
        requirement.textContent = result.watchremaining > 0
            ? await getString('watchrequirement', 'mod_trackedvideo', {
                percent: result.watchrequired,
                remaining: formatTime(result.watchremaining),
            })
            : await getString('watchrequirementmet', 'mod_trackedvideo', result.watchrequired);
        requirement.hidden = false;
    }
};

/**
 * Start a session.
 *
 * @returns {Promise}
 */
const start = async() => {
    try {
        const result = await call('mod_trackedvideo_start_session', {cmid, revision});
        if (result.replaced) {
            // The page shows a video that has been replaced: nothing here counts any more.
            stop();
            showSync('replaced');
            return;
        }
        token = result.token;
        seq = 0;
        intervalms = Math.max(5, result.intervalseconds) * 1000;
        noteSaved(true);
        await update(result);
    } catch (e) {
        // Not tracked now; the next heartbeat tries again.
        token = null;
        noteSaved(false);
    }
};

/**
 * Send one heartbeat (or start a session if there is none).
 */
const beat = async() => {
    if (busy) {
        return;
    }
    busy = true;
    try {
        if (!token) {
            await start();
            return;
        }
        seq += 1;
        const ranges = recorder ? recorder.take() : [];
        const counted = takeCounted();
        let result;
        try {
            result = await call('mod_trackedvideo_heartbeat', {
                cmid, token, seq, ranges, duration: playerDuration(), position: playerPosition(), ...counted,
            });
        } catch (e) {
            // Not sent (or the answer was lost): send the ranges and the counted time again with the next heartbeat.
            if (recorder) {
                recorder.restore(ranges);
            }
            restoreCounted(counted);
            noteSaved(false);
            throw e;
        }
        noteSaved(true);
        if (result.status === 'busy') {
            if (recorder) {
                recorder.restore(ranges);
            }
            restoreCounted(counted);
        }
        if (result.status === 'restart') {
            // Playback and counted time from the ended session are not carried into a new one.
            if (recorder) {
                recorder.discard();
            }
            activems = 0;
            fallbackms = 0;
            token = null;
            await start();
            return;
        }
        await update(result);
    } catch (e) {
        // Network or session trouble: time is not credited until heartbeats get through again.
    } finally {
        busy = false;
    }
};

/**
 * Wait before the next heartbeat: the interval with a little jitter, or longer while heartbeats fail.
 *
 * @returns {number} Milliseconds.
 */
const nextDelay = () => {
    const base = failures > 0 ? Math.min(MAX_BACKOFF_MS, intervalms * Math.pow(2, failures - 1)) : intervalms;
    return Math.round(base * (1 - JITTER + Math.random() * 2 * JITTER));
};

/**
 * Plan the next heartbeat.
 *
 * @param {number} delay Milliseconds.
 */
const schedule = (delay) => {
    if (timer !== null) {
        window.clearTimeout(timer);
    }
    timer = running ? window.setTimeout(tick, delay) : null;
};

/**
 * Send no more heartbeats from this page.
 */
const stop = () => {
    running = false;
    token = null;
    schedule(0);
};

/**
 * Send a heartbeat, then plan the next one.
 */
const tick = async() => {
    timer = null;
    await beat();
    schedule(nextDelay());
};

/**
 * Send a heartbeat now (the video paused, the page was hidden), unless one is on its way or heartbeats are failing.
 */
const flush = () => {
    if (running && token && !busy && failures === 0) {
        schedule(0);
    }
};

/**
 * The video length the player reports, 0 when unknown.
 *
 * @returns {number}
 */
const playerDuration = () => (recorder ? recorder.duration() : 0);

/**
 * The player's position in seconds, -1 when unknown (the video has not been started).
 *
 * @returns {number}
 */
const playerPosition = () => (recorder ? recorder.position() : -1);

/**
 * Try a last heartbeat as the page goes away. It may not arrive: the server never relies on it.
 */
const farewell = () => {
    running = false;
    if (timer !== null) {
        window.clearTimeout(timer);
        timer = null;
    }
    if (!token || !navigator.sendBeacon) {
        return;
    }
    seq += 1;
    const url = M.cfg.wwwroot + '/lib/ajax/service.php?sesskey=' + encodeURIComponent(M.cfg.sesskey) +
        '&info=mod_trackedvideo_heartbeat';
    const ranges = recorder ? recorder.take() : [];
    const args = {
        cmid, token, seq, ranges, duration: playerDuration(), position: playerPosition(), ...takeCounted(),
    };
    const body = JSON.stringify([{index: 0, methodname: 'mod_trackedvideo_heartbeat', args}]);
    navigator.sendBeacon(url, new Blob([body], {type: 'application/json'}));
    token = null;
};

/**
 * Start tracking the page.
 *
 * @param {number} coursemoduleid Course module id.
 * @param {number} intervalseconds Seconds between heartbeats.
 * @param {string} provider Player API to read playback from: 'youtube', 'vimeo', or '' for none.
 * @param {{visibleonly: boolean, fallback: boolean}} countrules The site's rules: count only while the page is
 *     showing; for YouTube and Vimeo, fall back to the page time when the player cannot be read.
 * @param {number} videorevision Revision of the video on the page.
 */
export const init = (coursemoduleid, intervalseconds, provider, countrules, videorevision) => {
    cmid = coursemoduleid;
    revision = videorevision || 1;
    intervalms = Math.max(5, intervalseconds) * 1000;
    rules = {
        visibleonly: !!(countrules && countrules.visibleonly),
        fallback: !countrules || countrules.fallback !== false,
    };
    const iframe = document.querySelector('[data-region="mod-trackedvideo"] iframe[data-region="player"]');
    if (provider && iframe) {
        // If the player API cannot be loaded (blocked, offline), the time on the page is the fallback.
        player = 'loading';
        watch(iframe, provider, rules.visibleonly).then((r) => {
            recorder = r;
            sample();
            player = r ? 'ready' : 'failed';
            counting = countsNow();
            showSync(syncshown === 'failed' ? 'failed' : '');
            return r;
        }).catch(() => {
            sample();
            player = 'failed';
            counting = countsNow();
            showSync(syncshown === 'failed' ? 'failed' : '');
        });
    }
    sample();
    window.setInterval(sample, SAMPLE_MS);
    document.addEventListener('visibilitychange', () => {
        sample();
        if (document.hidden) {
            // The page may not come back (a phone puts it away): save what there is now.
            flush();
        }
    });
    const run = async() => {
        running = true;
        await start();
        schedule(nextDelay());
    };
    window.addEventListener('pagehide', farewell);
    window.addEventListener('pageshow', (e) => {
        // Back from the back/forward cache: a new visit, a new session.
        if (e.persisted && !running) {
            run();
        }
    });
    run();
};

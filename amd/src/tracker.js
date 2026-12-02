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
 * The page also measures how many seconds since its previous heartbeat counted by the site's rules (only while
 * the page is showing; for YouTube and Vimeo only while the video plays) and sends that. The server credits no
 * more than it, nor more than its own clock allows.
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
/** @type {?number} Interval id. */
let timer = null;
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
/** @type {{visibleonly: boolean, playingonly: boolean}} The site's counting rules. */
let rules = {visibleonly: false, playingonly: false};
/** @type {number} Milliseconds that counted since the last heartbeat was sent. */
let activems = 0;
/** @type {number} Time of the last sample. */
let sampledat = Date.now();
/** @type {boolean} Whether the page was counting at the last sample. */
let counting = false;

/** @type {number} Milliseconds between samples of whether the page is counting. */
const SAMPLE_MS = 1000;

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
 * Whether time counts now, by the site's rules. Without a readable player, the video's state is unknown and
 * time on the page counts.
 *
 * @returns {boolean}
 */
const countsNow = () => {
    if (rules.visibleonly && document.hidden) {
        return false;
    }
    if (rules.playingonly && recorder) {
        return recorder.playing();
    }
    return true;
};

/**
 * Add the time since the last sample if the page was counting through it, then note whether it counts now.
 */
const sample = () => {
    const now = Date.now();
    if (counting) {
        activems += Math.max(0, now - sampledat);
    }
    sampledat = now;
    counting = countsNow();
};

/**
 * Take the whole seconds that counted, keeping the remainder for the next heartbeat.
 *
 * @returns {number}
 */
const takeActive = () => {
    sample();
    const seconds = Math.floor(activems / 1000);
    activems -= seconds * 1000;
    return seconds;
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
    }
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
 * Start a session.
 *
 * @returns {Promise}
 */
const start = async() => {
    try {
        const result = await call('mod_trackedvideo_start_session', {cmid});
        token = result.token;
        seq = 0;
        intervalms = Math.max(5, result.intervalseconds) * 1000;
        await update(result);
    } catch (e) {
        // Not tracked now; the next tick tries again.
        token = null;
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
        const activeseconds = takeActive();
        let result;
        try {
            result = await call('mod_trackedvideo_heartbeat', {
                cmid, token, seq, ranges, duration: playerDuration(), position: playerPosition(), activeseconds,
            });
        } catch (e) {
            // Not sent (or the answer was lost): send the ranges and the counted time again with the next heartbeat.
            if (recorder) {
                recorder.restore(ranges);
            }
            activems += activeseconds * 1000;
            throw e;
        }
        if (result.status === 'busy') {
            if (recorder) {
                recorder.restore(ranges);
            }
            activems += activeseconds * 1000;
        }
        if (result.status === 'restart') {
            // Playback and counted time from the ended session are not carried into a new one.
            if (recorder) {
                recorder.discard();
            }
            activems = 0;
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
    if (timer !== null) {
        window.clearInterval(timer);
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
        cmid, token, seq, ranges, duration: playerDuration(), position: playerPosition(), activeseconds: takeActive(),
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
 * @param {{visibleonly: boolean, playingonly: boolean}} countrules The site's rules: count only while the page is
 *     showing; for YouTube and Vimeo, count only while the video plays.
 */
export const init = (coursemoduleid, intervalseconds, provider, countrules) => {
    cmid = coursemoduleid;
    intervalms = Math.max(5, intervalseconds) * 1000;
    rules = {
        visibleonly: !!(countrules && countrules.visibleonly),
        playingonly: !!(countrules && countrules.playingonly),
    };
    sample();
    window.setInterval(sample, SAMPLE_MS);
    document.addEventListener('visibilitychange', sample);
    const iframe = document.querySelector('[data-region="mod-trackedvideo"] iframe[data-region="player"]');
    if (provider && iframe) {
        // If the player API cannot be loaded (blocked, offline), only the time on the page is counted.
        watch(iframe, provider, rules.visibleonly).then((r) => {
            recorder = r;
            return r;
        }).catch(() => null);
    }
    const run = async() => {
        await start();
        if (timer === null) {
            timer = window.setInterval(beat, intervalms);
        }
    };
    window.addEventListener('pagehide', farewell);
    window.addEventListener('pageshow', (e) => {
        // Back from the back/forward cache: a new visit, a new session.
        if (e.persisted && timer === null) {
            run();
        }
    });
    run();
};

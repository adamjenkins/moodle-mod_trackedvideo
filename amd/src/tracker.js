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
 * The page sends only its session token and a sequence number; the server decides how much time to
 * credit. Nothing here looks at the embedded player.
 *
 * @module     mod_trackedvideo/tracker
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import {getString} from 'core/str';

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
    if (result.met !== wasmet) {
        const status = root.querySelector('[data-region="status"]');
        if (status) {
            status.textContent = await getString(result.met ? 'statuscomplete' : 'statusincomplete', 'mod_trackedvideo');
        }
        const announce = root.querySelector('[data-region="announce"]');
        if (announce && result.met && wasmet === false) {
            announce.textContent = await getString('requirementmet', 'mod_trackedvideo');
        }
        wasmet = result.met;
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
        const result = await call('mod_trackedvideo_heartbeat', {cmid, token, seq});
        if (result.status === 'restart') {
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
    const body = JSON.stringify([{index: 0, methodname: 'mod_trackedvideo_heartbeat', args: {cmid, token, seq}}]);
    navigator.sendBeacon(url, new Blob([body], {type: 'application/json'}));
    token = null;
};

/**
 * Start tracking the page.
 *
 * @param {number} coursemoduleid Course module id.
 * @param {number} intervalseconds Seconds between heartbeats.
 */
export const init = (coursemoduleid, intervalseconds) => {
    cmid = coursemoduleid;
    intervalms = Math.max(5, intervalseconds) * 1000;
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

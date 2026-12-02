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
 * Reads which parts of the embedded video play, through the YouTube or Vimeo player API.
 *
 * About once a second the player's position is read. When it moved forward by no more than the wall-clock
 * time since the previous reading allows (at up to MAX_RATE), the part in between counts as played; a larger
 * jump is a seek and counts nothing. The played ranges are handed to the heartbeat, which sends them to the
 * server; the server decides what is credited.
 *
 * @module     mod_trackedvideo/playback
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** @type {number} Fastest playback rate counted (the server allows the same). */
const MAX_RATE = 2;
/** @type {number} Seconds of slack in a forward move between two readings. */
const SLACK = 1.5;
/** @type {number} Milliseconds between readings. */
const POLL_MS = 1000;
/** @type {number} Milliseconds to wait for a player API to load. */
const LOAD_TIMEOUT = 15000;
/** @type {number} Most ranges kept while the server cannot be reached. */
const MAX_RANGES = 200;

/**
 * Reject after a timeout.
 *
 * @param {Promise} promise
 * @param {number} ms
 * @returns {Promise}
 */
const withTimeout = (promise, ms) => Promise.race([
    promise,
    new Promise((resolve, reject) => {
        window.setTimeout(() => reject(new Error('timeout')), ms);
    }),
]);

/**
 * Load the YouTube IFrame player API once per page.
 *
 * @returns {Promise<Object>} window.YT
 */
const loadYouTube = () => withTimeout(new Promise((resolve, reject) => {
    if (window.YT && window.YT.Player) {
        resolve(window.YT);
        return;
    }
    const previous = window.onYouTubeIframeAPIReady;
    window.onYouTubeIframeAPIReady = () => {
        if (typeof previous === 'function') {
            previous();
        }
        resolve(window.YT);
    };
    const src = 'https://www.youtube.com/iframe_api';
    if (!document.querySelector('script[src="' + src + '"]')) {
        const script = document.createElement('script');
        script.src = src;
        script.async = true;
        script.onerror = () => reject(new Error('load'));
        document.head.appendChild(script);
    }
}), LOAD_TIMEOUT);

/**
 * Load the Vimeo player library. It is a UMD module, so it is loaded through RequireJS (a plain script tag
 * would make it call define() anonymously, which RequireJS refuses).
 *
 * @returns {Promise<Function>} The Vimeo Player class.
 */
const loadVimeo = () => withTimeout(new Promise((resolve, reject) => {
    window.require(['https://player.vimeo.com/api/player.js'], resolve, reject);
}), LOAD_TIMEOUT);

/**
 * A reader of the YouTube player: returns a function giving {playing, time, duration}.
 *
 * @param {HTMLIFrameElement} iframe
 * @returns {Promise<Function>}
 */
const youtubeReader = async(iframe) => {
    const YT = await loadYouTube();
    const player = await withTimeout(new Promise((resolve) => {
        const p = new YT.Player(iframe, {events: {onReady: () => resolve(p)}});
    }), LOAD_TIMEOUT);
    return async() => ({
        playing: player.getPlayerState() === YT.PlayerState.PLAYING,
        time: Number(player.getCurrentTime()) || 0,
        duration: Number(player.getDuration()) || 0,
    });
};

/**
 * A reader of the Vimeo player: returns a function giving {playing, time, duration}.
 *
 * @param {HTMLIFrameElement} iframe
 * @returns {Promise<Function>}
 */
const vimeoReader = async(iframe) => {
    const Player = await loadVimeo();
    const player = new Player(iframe);
    await withTimeout(player.ready(), LOAD_TIMEOUT);
    return async() => {
        const [paused, ended, time, duration] = await withTimeout(Promise.all([
            player.getPaused(), player.getEnded(), player.getCurrentTime(), player.getDuration(),
        ]), POLL_MS * 5);
        return {playing: !paused && !ended, time: Number(time) || 0, duration: Number(duration) || 0};
    };
};

/**
 * A reader for the player in an iframe.
 *
 * @param {HTMLIFrameElement} iframe
 * @param {string} provider 'youtube' or 'vimeo'.
 * @returns {Promise<Function>}
 */
const readerFor = (iframe, provider) => (provider === 'youtube' ? youtubeReader(iframe) : vimeoReader(iframe));

/**
 * The video's length in seconds, as the player reports it (0 when it cannot tell).
 *
 * The YouTube player may report 0 until it has loaded the video's details, so this asks a few times.
 *
 * @param {HTMLIFrameElement} iframe The player.
 * @param {string} provider 'youtube' or 'vimeo'.
 * @returns {Promise<number>}
 */
export const readDuration = async(iframe, provider) => {
    try {
        const read = await readerFor(iframe, provider);
        for (let attempt = 0; attempt < 10; attempt++) {
            const state = await read();
            if (state.duration > 0) {
                return Math.round(state.duration);
            }
            await new Promise((resolve) => window.setTimeout(resolve, POLL_MS));
        }
    } catch (e) {
        // No player API: the teacher types the duration.
    }
    return 0;
};

/**
 * Played ranges, merged, in seconds (floats until taken).
 */
class Ranges {
    /**
     * Constructor.
     */
    constructor() {
        /** @type {Array<Array<number>>} */
        this.list = [];
    }

    /**
     * Add [start, end), merging overlaps.
     *
     * @param {number} start
     * @param {number} end
     */
    add(start, end) {
        if (!(end > start)) {
            return;
        }
        const all = this.list.concat([[start, end]]).sort((a, b) => a[0] - b[0]);
        const merged = [];
        all.forEach(([s, e]) => {
            const last = merged[merged.length - 1];
            if (last && s <= last[1]) {
                last[1] = Math.max(last[1], e);
            } else {
                merged.push([s, e]);
            }
        });
        this.list = merged.slice(-MAX_RANGES);
    }

    /**
     * Take the ranges to send, as whole seconds, and empty the list.
     *
     * @returns {Array<{start: number, end: number}>}
     */
    take() {
        const out = this.list.map(([s, e]) => ({start: Math.floor(s), end: Math.ceil(e)}));
        this.list = [];
        return out;
    }

    /**
     * Put back ranges that could not be sent.
     *
     * @param {Array<{start: number, end: number}>} ranges
     */
    restore(ranges) {
        ranges.forEach((r) => this.add(r.start, r.end));
    }
}

/**
 * Start reading the player in an iframe.
 *
 * @param {HTMLIFrameElement} iframe The player.
 * @param {string} provider 'youtube' or 'vimeo'.
 * @returns {Promise<?{take: Function, restore: Function, discard: Function, duration: Function, position: Function}>}
 *     The recorder, or null when the player API cannot be used (blocked, offline); time on the page is still
 *     counted then.
 */
export const watch = async(iframe, provider) => {
    let read;
    try {
        read = await readerFor(iframe, provider);
    } catch (e) {
        return null;
    }
    const ranges = new Ranges();
    let last = null;
    let duration = 0;
    let position = -1;
    let reading = false;

    const tick = async() => {
        if (reading) {
            return;
        }
        reading = true;
        try {
            const state = await read();
            const now = Date.now();
            if (state.duration > 0) {
                duration = Math.round(state.duration);
            }
            // Remembered only once the video has been started: an unstarted player reports 0 (or the resume point).
            if (state.playing || position >= 0) {
                position = Math.floor(state.time);
            }
            if (!state.playing) {
                last = null;
                return;
            }
            if (last) {
                const wall = (now - last.wall) / 1000;
                const moved = state.time - last.time;
                if (moved > 0 && moved <= wall * MAX_RATE + SLACK) {
                    ranges.add(last.time, state.time);
                }
            }
            last = {time: state.time, wall: now};
        } catch (e) {
            // A reading failed: the next one starts a new stretch.
            last = null;
        } finally {
            reading = false;
        }
    };
    window.setInterval(tick, POLL_MS);

    return {
        take: () => ranges.take(),
        restore: (taken) => ranges.restore(taken),
        discard: () => {
            ranges.take();
        },
        duration: () => duration,
        position: () => position,
    };
};

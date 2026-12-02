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
 * Activity settings form: read the video's length from the preview player and fill an empty duration field.
 *
 * A value the teacher typed is never replaced; the note under the preview says what the player reported.
 *
 * @module     mod_trackedvideo/formduration
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import {readDuration} from 'mod_trackedvideo/playback';

/**
 * Seconds as m:ss, or h:mm:ss from an hour.
 *
 * @param {number} seconds
 * @returns {string}
 */
const formatTime = (seconds) => {
    const h = Math.floor(seconds / 3600);
    const m = Math.floor((seconds % 3600) / 60);
    const s = String(seconds % 60).padStart(2, '0');
    return h > 0 ? `${h}:${String(m).padStart(2, '0')}:${s}` : `${m}:${s}`;
};

/**
 * Read the length once the preview is on the page.
 *
 * @param {string} provider 'youtube' or 'vimeo'.
 */
export const init = async(provider) => {
    const iframe = document.querySelector('.mod-trackedvideo-preview iframe[data-region="player"]');
    const field = document.getElementById('id_durationminutes');
    const note = document.querySelector('.mod-trackedvideo-preview [data-region="durationnote"]');
    if (!iframe || !field) {
        return;
    }
    const seconds = await readDuration(iframe, provider);
    if (seconds <= 0) {
        return;
    }
    const minutes = Math.max(1, Math.round(seconds / 60));
    const filled = field.value.trim() === '';
    if (filled) {
        field.value = String(minutes);
        field.dispatchEvent(new Event('change', {bubbles: true}));
    }
    if (note) {
        note.textContent = await getString(filled ? 'durationfromvideo' : 'durationfromvideokept', 'mod_trackedvideo',
            {length: formatTime(seconds), minutes});
    }
};

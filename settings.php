<?php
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
 * Site settings for mod_trackedvideo.
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_configtextarea(
        'mod_trackedvideo/allowedhosts',
        new lang_string('allowedhosts', 'mod_trackedvideo'),
        new lang_string('allowedhosts_desc', 'mod_trackedvideo'),
        "www.youtube.com\nwww.youtube-nocookie.com\nplayer.vimeo.com",
        PARAM_RAW_TRIMMED
    ));
    $settings->add(new admin_setting_configcheckbox(
        'mod_trackedvideo/countvisible',
        new lang_string('countvisible', 'mod_trackedvideo'),
        new lang_string('countvisible_desc', 'mod_trackedvideo'),
        0
    ));
    $settings->add(new admin_setting_configselect(
        'mod_trackedvideo/playersize',
        new lang_string('playersize', 'mod_trackedvideo'),
        new lang_string('playersize_desc', 'mod_trackedvideo'),
        \mod_trackedvideo\local\embed::SIZE_LARGE,
        \mod_trackedvideo\local\embed::size_options()
    ));
    $settings->add(new admin_setting_heading(
        'mod_trackedvideo/playbackfeatures',
        new lang_string('playbackfeatures', 'mod_trackedvideo'),
        new lang_string('playbackfeatures_desc', 'mod_trackedvideo')
    ));
    $settings->add(new admin_setting_configcheckbox(
        'mod_trackedvideo/pagefallback',
        new lang_string('pagefallback', 'mod_trackedvideo'),
        new lang_string('pagefallback_desc', 'mod_trackedvideo'),
        0
    ));
    $settings->add(new admin_setting_configcheckbox(
        'mod_trackedvideo/autoduration',
        new lang_string('autoduration', 'mod_trackedvideo'),
        new lang_string('autoduration_desc', 'mod_trackedvideo'),
        1
    ));
    $settings->add(new admin_setting_configcheckbox(
        'mod_trackedvideo/resume',
        new lang_string('resume', 'mod_trackedvideo'),
        new lang_string('resume_desc', 'mod_trackedvideo'),
        1
    ));
    $settings->add(new admin_setting_configcheckbox(
        'mod_trackedvideo/watchedbar',
        new lang_string('watchedbar', 'mod_trackedvideo'),
        new lang_string('watchedbar_desc', 'mod_trackedvideo'),
        1
    ));
}

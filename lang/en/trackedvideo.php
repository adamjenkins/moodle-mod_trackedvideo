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
 * English strings for mod_trackedvideo.
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['allowedhosts'] = 'Allowed video hosts';
$string['allowedhosts_desc'] = 'Hosts that embedded videos may be loaded from, one per line, for example <code>www.youtube.com</code>. Start a line with <code>*.</code> to allow every subdomain of a domain, for example <code>*.panopto.com</code>. Only https addresses on the standard port are accepted; lines with a port, path or other characters are ignored. Videos from hosts not listed here are not shown.';
$string['changewarning'] = '{$a->count} learner(s) already have viewing time on this activity. Changing the video or the required time does not erase it: learners who already met the requirement stay complete, and learners whose time meets a lower requirement become complete. To make learners watch again, reset their time in the <a href="{$a->url}">viewing report</a>.';
$string['complete'] = 'Complete';
$string['completiondetail:requiredtime'] = 'Spend {$a} minutes on the page';
$string['completionrequiredtime'] = 'Spend the required viewing time on the activity page';
$string['completionrequiredtime_help'] = 'The activity is marked complete once the learner\'s time on the activity page reaches the required viewing time. Time counts while the page is open, whether the video is playing or not.';
$string['completionstatus'] = 'Completion status';
$string['durationminutes'] = 'Recording duration (minutes)';
$string['durationminutes_help'] = 'The length of the recording, for reference. If the required viewing time is left empty, it is set to this duration.';
$string['embedcode'] = 'Video embed code';
$string['embedcode_help'] = 'Paste the iframe embed code from the video provider, for example <code>&lt;iframe src="https://www.youtube-nocookie.com/embed/..."&gt;&lt;/iframe&gt;</code>, or just the https address of the player. Only the iframe is kept: its address, title, permissions (such as fullscreen) and proportions. Other code, such as scripts, is discarded. The address must be on a host the site administrator allows.';
$string['embeddiscarded'] = 'Only the iframe is used. Other code in the embed code ({$a} element(s), such as scripts or wrappers) was discarded.';
$string['embederror_empty'] = 'Paste the iframe embed code of the video.';
$string['embederror_host'] = 'Videos from {$a} are not allowed on this site. Ask the site administrator to add the host to the allowed video hosts.';
$string['embederror_manyiframes'] = 'The embed code contains more than one iframe. Paste the code of one video.';
$string['embederror_nohosts'] = 'No video hosts are allowed on this site yet. Ask the site administrator to set the allowed video hosts.';
$string['embederror_noiframe'] = 'No iframe was found in the embed code. Paste the embed code from the video provider (it starts with iframe), or the https address of the player.';
$string['embederror_nothttps'] = 'The video address must be a valid https address.';
$string['embederror_toolong'] = 'The embed code is too long (more than {$a} characters).';
$string['eventprogressreset'] = 'Viewing time reset';
$string['eventreportviewed'] = 'Viewing report viewed';
$string['eventviewingrequirementmet'] = 'Required viewing time met';
$string['filterall'] = 'All';
$string['filterstatus'] = 'Completion status';
$string['incomplete'] = 'Incomplete';
$string['lastupdate'] = 'Last update';
$string['minutesrange'] = 'Enter a whole number of minutes from 0 to {$a}.';
$string['modulename'] = 'Tracked video';
$string['modulename_help'] = 'A tracked video shows an embedded video (an iframe from a video provider) and records how long each learner spends on the activity page. The activity can be marked complete automatically once a learner has spent the required time on the page.

Time on the page is counted whether the video is playing or paused; it is not a measure of what was watched.';
$string['modulenameplural'] = 'Tracked videos';
$string['noplayer'] = 'This activity cannot show its video at the moment, so viewing time is not recorded.';
$string['noplayerlearner'] = 'This recording is unavailable at the moment, so your viewing time is not being counted. Please tell your teacher.';
$string['noplayerteacher'] = 'The video cannot be shown: {$a} Learners\' viewing time is not being counted until the video can be shown again. Time already recorded is kept.';
$string['notracking'] = 'Viewing time is recorded only for logged-in users.';
$string['nottracked'] = 'Your time on this page is not recorded: only learners logged in as themselves have their viewing time recorded.';
$string['overridden'] = '{$a} (overridden)';
$string['pagetimeexplained'] = 'Viewing time (page time) is the time each learner has had this activity page open, added up over all their visits. It does not measure whether the video was playing or watched. Time can go unrecorded while a device sleeps, loses its connection or a browser pauses a background tab.';
$string['pluginadministration'] = 'Tracked video administration';
$string['pluginname'] = 'Tracked video';
$string['preview'] = 'Preview';
$string['previewembed'] = 'Preview video';
$string['privacy:metadata:progress'] = 'The time each user has spent on the activity page.';
$string['privacy:metadata:progress:creditedto'] = 'The time up to which page time has been credited.';
$string['privacy:metadata:progress:timecreated'] = 'When the user first had page time credited.';
$string['privacy:metadata:progress:timemodified'] = 'When page time was last credited.';
$string['privacy:metadata:progress:timereached'] = 'When the user first met the required viewing time.';
$string['privacy:metadata:progress:totalseconds'] = 'The total time on the activity page, in seconds.';
$string['privacy:metadata:progress:userid'] = 'The user.';
$string['privacy:metadata:session'] = 'Activity pages the user has open, which report that they are still open.';
$string['privacy:metadata:session:lastheartbeat'] = 'When the page last reported that it was open.';
$string['privacy:metadata:session:lastseq'] = 'The number of the last report from the page.';
$string['privacy:metadata:session:timecreated'] = 'When the page was opened.';
$string['privacy:metadata:session:token'] = 'A random identifier of the open page.';
$string['privacy:metadata:session:userid'] = 'The user.';
$string['privacy:metadata:videoprovider'] = 'The video is loaded from the external video provider chosen by the teacher, which receives the request from the user\'s browser under the site\'s arrangements with that provider.';
$string['privacy:metadata:videoprovider:ipaddress'] = 'The user\'s IP address, sent by the browser when the video loads.';
$string['progresstext'] = 'Viewing time: {$a->minutes} of {$a->required} minutes';
$string['recording'] = 'Recording';
$string['report'] = 'Viewing report';
$string['requiredminutes'] = 'Required viewing time (minutes)';
$string['requiredminutes_help'] = 'How many minutes a learner must spend on the activity page for the activity to count as complete. Leave empty to use the recording duration. It may be shorter than the recording.';
$string['requiredtime'] = 'Required time (minutes)';
$string['requiredtimeneeded'] = 'Enter the required viewing time, or the recording duration.';
$string['requirementmet'] = 'You have spent the required viewing time on this activity.';
$string['resetall'] = 'Reset everyone\'s viewing time';
$string['resetallconfirm'] = 'Reset the viewing time of every user on this activity to zero? Their completion is recalculated: completion that came from the viewing time is removed. This cannot be undone.';
$string['resetcourseprogress'] = 'Delete viewing time';
$string['resetdone'] = 'Viewing time reset for {$a} user(s).';
$string['resetuser'] = 'Reset';
$string['resetuserconfirm'] = 'Reset the viewing time of {$a} on this activity to zero? Their completion is recalculated: completion that came from the viewing time is removed. This cannot be undone.';
$string['resetuserlabel'] = 'Reset the viewing time of {$a}';
$string['showprogress'] = 'Show viewing progress';
$string['showprogress_desc'] = 'Show learners their viewing time and the required time';
$string['statuscomplete'] = 'Complete';
$string['statusincomplete'] = 'Incomplete';
$string['taskcleanupsessions'] = 'Delete ended tracked video viewing sessions';
$string['trackedvideo:addinstance'] = 'Add a new tracked video';
$string['trackedvideo:manage'] = 'Change the video embed code of a tracked video';
$string['trackedvideo:resetprogress'] = 'Reset learners\' viewing time';
$string['trackedvideo:view'] = 'View a tracked video';
$string['trackedvideo:viewreports'] = 'View the viewing report';
$string['trackingnotice'] = 'This activity records how long you have this page open, for activity completion. Time counts whether the video is playing or not.';
$string['userid'] = 'User ID';
$string['videosettings'] = 'Video';
$string['viewingtime'] = 'Viewing time (page time, minutes)';

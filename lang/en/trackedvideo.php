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
$string['autoduration'] = 'Read the video length automatically';
$string['autoduration_desc'] = 'In the activity settings, the preview of a YouTube or Vimeo video reports the video\'s length and fills an empty recording duration. A duration the teacher typed is never replaced.';
$string['changewarning'] = '{$a->count} learner(s) already have viewing time on this activity. Changing the video or the required time does not erase it: learners who already met the requirement stay complete, and learners whose time meets a lower requirement become complete. To make learners watch again, reset their time in the <a href="{$a->url}">viewing report</a>.';
$string['check'] = 'Check';
$string['checkexcess'] = 'Playback reported beyond what the time on the page allows, or past the end of the video: {$a} min (not counted).';
$string['checkexplained'] = 'Check notes where the evidence of viewing is weaker: playback reported beyond what the time on the page allows, or past the end of the video (neither is counted), and time counted from the page because the player could not report playback. Both can have ordinary causes, such as a browser extension that blocks the player\'s reports, a dropped connection or a second device, so treat a note as a reason to look, not as a conclusion.';
$string['checkfallback'] = 'Counted from time on the page because the player could not report playback: {$a} min.';
$string['complete'] = 'Complete';
$string['completiondetail:requiredtime'] = 'Reach {$a} minutes of viewing time';
$string['completiondetail:watchpercent'] = 'Watch {$a}% of the video';
$string['completionrequiredtime'] = 'Spend the required viewing time on the activity page';
$string['completionrequiredtime_help'] = 'The activity is marked complete once the learner\'s viewing time reaches the required viewing time. For YouTube and Vimeo videos, viewing time is the time the video plays (or, if the player cannot report, the time on the page); for other hosts, the time on the page. By default time counts only while the page is showing on screen.';
$string['completionstatus'] = 'Completion status';
$string['completionwatchpercent'] = 'Watch at least this percentage of the video';
$string['completionwatchpercent_help'] = 'The activity is marked complete once the learner has played this percentage of the video. Each part of the video counts once, however often it is replayed, and parts skipped by moving the slider forward do not count. Playback is reported by the YouTube and Vimeo players only; when the player cannot report during a visit, the time on the page counts instead (unless the site administrator has switched this off). For videos from other hosts, use the viewing time rule.';
$string['completionwatchpercentvalue'] = 'Percentage of the video';
$string['countnote_fallback'] = 'If the player cannot report playback, time with the page showing counts instead.';
$string['countnote_page'] = 'Viewing time counts while the page is open, whether the video is playing or not.';
$string['countnote_pagevisible'] = 'Viewing time counts while the page is showing on screen, whether the video is playing or not.';
$string['countnote_playing'] = 'Viewing time counts while the video plays.';
$string['countnote_playingvisible'] = 'Viewing time counts while the video plays and the page is showing on screen.';
$string['countvisible'] = 'Count only while the page is showing';
$string['countvisible_desc'] = 'Viewing time and playback count only while the activity page is showing on screen: not while it is in a background tab, the window is minimised or the screen is locked. Applies to every host.';
$string['durationfromvideo'] = 'The video is {$a->length} long: the recording duration was set to {$a->minutes} minutes.';
$string['durationfromvideokept'] = 'The video is {$a->length} long (about {$a->minutes} minutes). The recording duration you entered was kept.';
$string['durationminutes'] = 'Recording duration (minutes)';
$string['durationminutes_help'] = 'The length of the recording, for reference. If the required viewing time is left empty, it is set to this duration.';
$string['durationneeded'] = 'Enter the recording duration: the share of the video watched, and the grade, are measured against it.';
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
$string['grademethod'] = 'Grade by';
$string['grademethod_help'] = 'How the grade is worked out from the viewing.

* **The share of the video watched**: watching half of the video gives half the grade. For videos that do not report playback (hosts other than YouTube and Vimeo), the time on the page as a share of the required time.
* **Grade steps**: each step gives a share of the grade once a learner has watched for at least its number of minutes, and the highest step reached counts. For example: 5 minutes or more, 50% of the grade; 10 minutes or more, 100%. The minutes are the distinct minutes of the video played (watching a part again does not count twice), plus time on the page when the player could not report; for videos that do not report playback, the time on the page.';
$string['grademethodproportional'] = 'The share of the video watched';
$string['grademethodsteps'] = 'Grade steps (minutes watched)';
$string['gradepointsonly'] = 'Use a point grade. The grade is the share of the video watched (or, for videos that do not report playback, the viewing time as a share of the required time), as points.';
$string['gradestep'] = 'Step {no}';
$string['gradestepadd'] = 'Add 2 more steps';
$string['gradestepduplicate'] = 'Another step has the same number of minutes.';
$string['gradestepinvalid'] = 'Enter whole minutes from 1 to {$a} and a share of the grade from 1 to 100.';
$string['gradestepminutes'] = 'Minutes watched';
$string['gradestepminutesunit'] = 'minutes or more:';
$string['gradesteppercent'] = 'Share of the grade (%)';
$string['gradesteppercentunit'] = '% of the grade';
$string['gradestepsneeded'] = 'Add at least one grade step, or grade by the share of the video watched.';
$string['gradestepsrise'] = 'A step with more minutes must give more of the grade than the steps before it.';
$string['incomplete'] = 'Incomplete';
$string['lastupdate'] = 'Last update';
$string['minutesrange'] = 'Enter a whole number of minutes from 0 to {$a}.';
$string['modulename'] = 'Tracked video';
$string['modulename_help'] = 'A tracked video shows an embedded video (an iframe from a video provider) and records each learner\'s viewing. For YouTube and Vimeo videos the player\'s reports of which parts play are the evidence of viewing, confirmed by the time on the page; when the player cannot report, the time on the page counts instead. For other hosts, the time on the page is the measure.

The activity can be marked complete automatically once a learner has played a percentage of the video (YouTube and Vimeo), reached the required viewing time, or both, and can give a grade for the share of the video watched.

By default, time counts only while the page is showing on screen.';
$string['modulenameplural'] = 'Tracked videos';
$string['noplayer'] = 'This activity cannot show its video at the moment, so viewing time is not recorded.';
$string['noplayerlearner'] = 'This recording is unavailable at the moment, so your viewing time is not being counted. Please tell your teacher.';
$string['noplayerteacher'] = 'The video cannot be shown: {$a} Learners\' viewing time is not being counted until the video can be shown again. Time already recorded is kept.';
$string['notracking'] = 'Viewing time is recorded only for logged-in users.';
$string['nottracked'] = 'Your time on this page is not recorded: only learners logged in as themselves have their viewing time recorded.';
$string['overridden'] = '{$a} (overridden)';
$string['pagefallback'] = 'Use time on the page when the player cannot report';
$string['pagefallback_desc'] = 'For YouTube and Vimeo videos, viewing time and the share watched come from the player\'s reports of playback, and the time on the page only confirms them. When the player cannot report during a visit (for example, a browser extension or a network filter blocks it), the time with the page showing counts instead, toward viewing time and the share watched, and the viewing report notes it. While this is off, nothing is counted for such a visit.';
$string['pagetimeexplained'] = 'Viewing time is added up over all of each learner\'s visits. Time can go unrecorded while a device sleeps, loses its connection or a browser pauses a background tab.';
$string['playbackfeatures'] = 'YouTube and Vimeo features';
$string['playbackfeatures_desc'] = 'Optional features for videos whose player reports playback (YouTube and Vimeo). Each can be switched off.';
$string['pluginadministration'] = 'Tracked video administration';
$string['pluginname'] = 'Tracked video';
$string['preview'] = 'Preview';
$string['previewembed'] = 'Preview video';
$string['privacy:metadata:progress'] = 'The time each user has spent on the activity page.';
$string['privacy:metadata:progress:creditedto'] = 'The time up to which page time has been credited.';
$string['privacy:metadata:progress:excessseconds'] = 'Playback reported beyond the time the page was open or past the end of the video, in seconds, which was not counted.';
$string['privacy:metadata:progress:fallbackseconds'] = 'Seconds of time on the page counted because the video player could not report playback.';
$string['privacy:metadata:progress:lastposition'] = 'Where in the video the user last was, in seconds, so the video can continue from there.';
$string['privacy:metadata:progress:playedseconds'] = 'The playback counted, in seconds, repeats included.';
$string['privacy:metadata:progress:timecreated'] = 'When the user first had page time credited.';
$string['privacy:metadata:progress:timemodified'] = 'When page time was last credited.';
$string['privacy:metadata:progress:timereached'] = 'When the user first met the required viewing time.';
$string['privacy:metadata:progress:timewatched'] = 'When the user first watched the required percentage of the video.';
$string['privacy:metadata:progress:totalseconds'] = 'The viewing time credited, in seconds: time on the activity page, or for YouTube and Vimeo videos the time the video played.';
$string['privacy:metadata:progress:userid'] = 'The user.';
$string['privacy:metadata:progress:watchedmap'] = 'Which seconds of the video the user has played.';
$string['privacy:metadata:progress:watchedseconds'] = 'How many seconds of the video the user has played, each counted once.';
$string['privacy:metadata:session'] = 'Activity pages the user has open, which report that they are still open.';
$string['privacy:metadata:session:lastheartbeat'] = 'When the page last reported that it was open.';
$string['privacy:metadata:session:lastseq'] = 'The number of the last report from the page.';
$string['privacy:metadata:session:timecreated'] = 'When the page was opened.';
$string['privacy:metadata:session:token'] = 'A random identifier of the open page.';
$string['privacy:metadata:session:userid'] = 'The user.';
$string['privacy:metadata:videoprovider'] = 'The video is loaded from the external video provider chosen by the teacher, which receives the request from the user\'s browser under the site\'s arrangements with that provider.';
$string['privacy:metadata:videoprovider:ipaddress'] = 'The user\'s IP address, sent by the browser when the video loads.';
$string['privacy:metadata:videoprovider:playback'] = 'For YouTube and Vimeo videos, the page loads the provider\'s player library, which reads the player\'s position and state in the user\'s browser.';
$string['progresstext'] = 'Viewing time: {$a->minutes} of {$a->required} minutes';
$string['recording'] = 'Recording';
$string['report'] = 'Viewing report';
$string['requiredminutes'] = 'Required viewing time (minutes)';
$string['requiredminutes_help'] = 'How many minutes of viewing time a learner needs for the activity to count as complete: for YouTube and Vimeo videos the time the video plays, for other hosts the time on the page. Leave empty to use the recording duration. It may be shorter than the recording.';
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
$string['resume'] = 'Continue where learners left off';
$string['resume_desc'] = 'When a learner comes back to a YouTube or Vimeo video, it starts where they left off (unless they had reached the end). While this is off, positions are not recorded.';
$string['resumingat'] = 'The video continues from {$a}, where you left off.';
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
$string['trackingnotice'] = 'This activity records how long you have this page open, for activity completion.';
$string['trackingnoticeplayback'] = 'This activity records which parts of the video you play, and how long you have this page open, for activity completion and grading.';
$string['userid'] = 'User ID';
$string['videosettings'] = 'Video';
$string['viewingtime'] = 'Viewing time (minutes)';
$string['watchedbar'] = 'Show watched parts in the viewing report';
$string['watchedbar_desc'] = 'The viewing report shows, for each learner, a bar across the video\'s length with the parts they watched filled in, so skipped parts show as gaps.';
$string['watchedexplained'] = 'Watched (%) is the share of the video each learner has played, each part counted once, as reported by the YouTube or Vimeo player, plus any time counted from the page because the player could not report (see Check). A jump forward is a seek and does not count; playback faster than twice normal speed, and playback reported beyond what the time on the page allows, is not counted.';
$string['watchednone'] = 'Nothing watched yet';
$string['watchedparts'] = 'Watched parts';
$string['watchedpartslabel'] = 'Watched parts: {$a}';
$string['watchedpercent'] = 'Watched (%)';
$string['watchedtext'] = 'Watched: {$a}% of the video';
$string['watchpercentnoplayback'] = 'This video\'s host does not report playback, so the share watched cannot be measured. Use the viewing time rule, or a YouTube or Vimeo video.';
$string['watchpercentrange'] = 'Enter a whole number from 1 to 100.';

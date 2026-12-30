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
$string['changethreshold'] = 'Change the percentage required';
$string['changewarning'] = '{$a->count} learner(s) already have viewing time on this activity. Changing the required time does not erase it: learners who already met the requirement stay complete, and learners whose time meets a lower requirement become complete. Replacing the video with a different one clears which parts each learner has watched, so they start the new video from zero; their viewing time, completion and any grade already earned are kept. To make learners watch again, reset their time in the <a href="{$a->url}">viewing report</a>.';
$string['check'] = 'Check';
$string['checkexcess'] = 'Playback reported beyond what the time on the page allows, or past the end of the video: {$a} min (not counted).';
$string['checkexplained'] = 'Check notes where the evidence of viewing is weaker: playback reported beyond what the time on the page allows, or past the end of the video (neither is counted), and time on the page while the player could not report playback (counted only if the site allows it). These can have ordinary causes, such as a browser extension that blocks the player\'s reports, a dropped connection or a second device, so treat a note as a reason to look, not as a conclusion.';
$string['checkfallback'] = 'Counted from time on the page because the player could not report playback: {$a} min.';
$string['checkunverified'] = 'The player could not report playback during {$a} min of time on the page; that time was not counted.';
$string['complete'] = 'Complete';
$string['completiondetail:requiredtime'] = 'Reach {$a} minutes of viewing time';
$string['completiondetail:watchpercent'] = 'Watch {$a}% of the video';
$string['completionrequiredtime'] = 'Spend the required viewing time on the activity page';
$string['completionrequiredtime_help'] = 'The activity is marked complete once the learner\'s viewing time reaches the required viewing time. For YouTube and Vimeo videos, viewing time is the time the video plays; for other hosts, the time on the page. For YouTube and Vimeo videos the share of the video watched is usually the better rule.';
$string['completionstatus'] = 'Completion status';
$string['completionwatchpercent'] = 'Watch at least this percentage of the video';
$string['completionwatchpercent_help'] = 'The activity is marked complete once the learner has played this percentage of the video (65% unless you change it). Each part of the video counts once, however often it is replayed, and parts skipped by moving the slider forward do not count. Playback is reported by the YouTube and Vimeo players only. Time on the page does not count toward it, unless the site administrator has chosen to count it when the player cannot report. For videos from other hosts, use the viewing time rule. After learners have completed the activity you can still change the percentage, from the viewing report: learners who already met it stay complete.';
$string['completionwatchpercentvalue'] = 'Percentage of the video';
$string['countnote_fallback'] = 'If the player cannot report playback, time with the page showing counts instead.';
$string['countnote_page'] = 'Viewing time counts while the page is open, whether the video is playing or not.';
$string['countnote_pagevisible'] = 'Viewing time counts while the page is showing on screen, whether the video is playing or not.';
$string['countnote_playing'] = 'Viewing time counts while the video plays.';
$string['countnote_playingvisible'] = 'Viewing time counts while the video plays and the page is showing on screen.';
$string['countvisible'] = 'Count only while the page is showing';
$string['countvisible_desc'] = 'Viewing time and playback count only while the activity page is showing on screen: not while it is in a background tab, the window is minimised or the screen is locked. Applies to every host. While this is off (the default), a video that keeps playing in a background tab counts as long as its player reports it, and for other hosts the time the page is open counts.';
$string['durationfromvideo'] = 'The video is {$a->length} long: the recording duration was set to {$a->minutes} minutes.';
$string['durationfromvideokept'] = 'The video is {$a->length} long (about {$a->minutes} minutes). The recording duration you entered was kept.';
$string['durationminutes'] = 'Recording duration (minutes)';
$string['durationminutes_help'] = 'The length of the recording, for reference. If the required viewing time is left empty, it is set to this duration.';
$string['durationneeded'] = 'Enter the recording duration: the share of the video watched, and the grade, are measured against it.';
$string['embedcode'] = 'Video link or embed code';
$string['embedcode_help'] = 'Paste the link to the video\'s page, for example <code>https://vimeo.com/123456789</code> (for an unlisted Vimeo video, the link with its privacy code, such as <code>https://vimeo.com/123456789/abcdef1234</code>), or the iframe embed code from the video provider. Vimeo and YouTube links are turned into the address of their player. From embed code only the iframe is kept: its address, title, permissions (such as fullscreen) and proportions; other code, such as scripts, is discarded. The address must be on a host the site administrator allows. Replacing the video with a different one clears which parts learners have watched; pasting other code for the same video does not.';
$string['embeddiscarded'] = 'Only the iframe is used. Other code in the embed code ({$a} element(s), such as scripts or wrappers) was discarded.';
$string['embederror_empty'] = 'Paste the link to the video, or its iframe embed code.';
$string['embederror_host'] = 'Videos from {$a} are not allowed on this site. Ask the site administrator to add the host to the allowed video hosts.';
$string['embederror_manyiframes'] = 'The embed code contains more than one iframe. Paste the code of one video.';
$string['embederror_nohosts'] = 'No video hosts are allowed on this site yet. Ask the site administrator to set the allowed video hosts.';
$string['embederror_noiframe'] = 'No iframe was found in the embed code. Paste the link to the video, or the embed code from the video provider (it starts with iframe).';
$string['embederror_nothttps'] = 'The video address must be a valid https address.';
$string['embederror_toolong'] = 'The embed code is too long (more than {$a} characters).';
$string['eventprogressreset'] = 'Viewing time reset';
$string['eventreportviewed'] = 'Viewing report viewed';
$string['eventthresholdchanged'] = 'Watched percentage required changed';
$string['eventvideofullywatched'] = 'All of the video watched';
$string['eventviewingrequirementmet'] = 'Required viewing time met';
$string['filterall'] = 'All';
$string['filterstatus'] = 'Completion status';
$string['firstview'] = 'First viewed';
$string['fullviews'] = 'Full views';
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
$string['lastaccess'] = 'Last visit';
$string['lastupdate'] = 'Last update';
$string['lastview'] = 'Last viewed';
$string['metatthreshold'] = '{$a->status} (met at {$a->percent}%)';
$string['minutesrange'] = 'Enter a whole number of minutes from 0 to {$a}.';
$string['modulename'] = 'Tracked video';
$string['modulename_help'] = 'A tracked video shows a video from a video provider and records each learner\'s viewing. For YouTube and Vimeo videos the player\'s reports of which parts play are the evidence of viewing, confirmed by the time on the page. For other hosts, the time on the page is the measure.

The activity can be marked complete automatically once a learner has played a percentage of the video (65% by default; YouTube and Vimeo), reached the required viewing time, or both, and can give a grade for the share of the video watched. The viewing report shows each learner\'s viewing, and which parts of the video learners played.';
$string['modulenameplural'] = 'Tracked videos';
$string['noplayer'] = 'This activity cannot show its video at the moment, so viewing time is not recorded.';
$string['noplayerlearner'] = 'This recording is unavailable at the moment, so your viewing time is not being counted. Please tell your teacher.';
$string['noplayerteacher'] = 'The video cannot be shown: {$a} Learners\' viewing time is not being counted until the video can be shown again. Time already recorded is kept.';
$string['notracking'] = 'Viewing time is recorded only for logged-in users.';
$string['nottracked'] = 'Your time on this page is not recorded: only learners logged in as themselves have their viewing time recorded.';
$string['overridden'] = '{$a} (overridden)';
$string['pagefallback'] = 'Use time on the page when the player cannot report';
$string['pagefallback_desc'] = 'For YouTube and Vimeo videos, viewing time and the share watched come from the player\'s reports of playback, and the time on the page only confirms them. When the player cannot report during a visit (for example, a browser extension or a network filter blocks it), this setting counts the time on the page instead, toward viewing time and the share watched, and the viewing report notes it. While it is off (the default), such time is recorded and noted in the viewing report but counts for nothing, so time on the page alone never completes the activity.';
$string['pagetimeexplained'] = 'Viewing time is added up over all of each learner\'s visits. Time can go unrecorded while a device sleeps, loses its connection or a browser pauses a background tab.';
$string['playbackfeatures'] = 'YouTube and Vimeo features';
$string['playbackfeatures_desc'] = 'Optional features for videos whose player reports playback (YouTube and Vimeo). Each can be switched off.';
$string['playedminutes'] = 'Played (min)';
$string['playedparts'] = 'Which parts were played';
$string['playedpartsall'] = 'All learners ({$a})';
$string['playedpartsaxis'] = 'Average share played (%)';
$string['playedpartsexplained'] = 'For each {$a->bin}-minute part of the video, the average share of it played: over all {$a->learners} learner(s), and over the {$a->viewers} who played any of the video. A learner who played half of a part counts as half. Low bars can show parts that were skipped, or where learners stopped; they say nothing about what was learned.';
$string['playedpartspart'] = 'Part of the video';
$string['playedpartsviewers'] = 'Learners who played the video ({$a})';
$string['playersize'] = 'Player size';
$string['playersize_desc'] = 'The player size new activities start with. Changing it does not change existing activities.';
$string['playersize_full'] = 'Full width';
$string['playersize_help'] = 'How wide the player is: small (up to 480 pixels), medium (640), large (960) or the full width of the page. On a narrow screen the player is never wider than the page, and the video keeps its proportions. Changing the size does not affect learners\' progress.';
$string['playersize_large'] = 'Large (960 px)';
$string['playersize_medium'] = 'Medium (640 px)';
$string['playersize_small'] = 'Small (480 px)';
$string['playerunavailable'] = 'The video player is not reporting what you watch, so your viewing is not being counted. Reloading the page may help; if it does not, please tell your teacher.';
$string['playerunavailablefallback'] = 'The video player is not reporting what you watch, so the time you have this page open is counted instead.';
$string['pluginadministration'] = 'Tracked video administration';
$string['pluginname'] = 'Tracked video';
$string['preview'] = 'Preview';
$string['previewembed'] = 'Preview video';
$string['privacy:metadata:progress'] = 'The time each user has spent on the activity page.';
$string['privacy:metadata:progress:creditedto'] = 'The time up to which page time has been credited.';
$string['privacy:metadata:progress:excessseconds'] = 'Playback reported beyond the time the page was open or past the end of the video, in seconds, which was not counted.';
$string['privacy:metadata:progress:fallbackseconds'] = 'Seconds of time on the page counted because the video player could not report playback.';
$string['privacy:metadata:progress:gradefloor'] = 'The share of the grade the user had earned when the video was replaced, as a percentage.';
$string['privacy:metadata:progress:lastposition'] = 'Where in the video the user last was, in seconds, so the video can continue from there.';
$string['privacy:metadata:progress:playedseconds'] = 'The playback counted, in seconds, repeats included.';
$string['privacy:metadata:progress:timecreated'] = 'When the user first had page time credited.';
$string['privacy:metadata:progress:timefirstview'] = 'When the user first played the video.';
$string['privacy:metadata:progress:timefullywatched'] = 'When the user had first watched all of the video.';
$string['privacy:metadata:progress:timelastaccess'] = 'When the user last visited the activity page.';
$string['privacy:metadata:progress:timelastview'] = 'When the user last played the video.';
$string['privacy:metadata:progress:timemodified'] = 'When page time was last credited.';
$string['privacy:metadata:progress:timereached'] = 'When the user first met the required viewing time.';
$string['privacy:metadata:progress:timewatched'] = 'When the user first watched the required percentage of the video.';
$string['privacy:metadata:progress:totalseconds'] = 'The viewing time credited, in seconds: time on the activity page, or for YouTube and Vimeo videos the time the video played.';
$string['privacy:metadata:progress:unverifiedseconds'] = 'Seconds of time on the page while the video player could not report playback, which were not counted.';
$string['privacy:metadata:progress:userid'] = 'The user.';
$string['privacy:metadata:progress:views'] = 'How many viewing sessions (visits in which the video played) the user had.';
$string['privacy:metadata:progress:visits'] = 'How many times the user visited the activity page.';
$string['privacy:metadata:progress:watchedmap'] = 'Which seconds of the video the user has played.';
$string['privacy:metadata:progress:watchedseconds'] = 'How many seconds of the video the user has played, each counted once.';
$string['privacy:metadata:progress:watchthreshold'] = 'The percentage of the video required when the user met the completion rule.';
$string['privacy:metadata:session'] = 'Activity pages the user has open, which report that they are still open.';
$string['privacy:metadata:session:lastheartbeat'] = 'When the page last reported that it was open.';
$string['privacy:metadata:session:lastplayed'] = 'When the open page last reported the video playing.';
$string['privacy:metadata:session:lastseq'] = 'The number of the last report from the page.';
$string['privacy:metadata:session:revision'] = 'Which of the activity\'s videos the page shows.';
$string['privacy:metadata:session:timecreated'] = 'When the page was opened.';
$string['privacy:metadata:session:token'] = 'A random identifier of the open page.';
$string['privacy:metadata:session:userid'] = 'The user.';
$string['privacy:metadata:videoprovider'] = 'The video is loaded from the external video provider chosen by the teacher, which receives the request from the user\'s browser under the site\'s arrangements with that provider.';
$string['privacy:metadata:videoprovider:ipaddress'] = 'The user\'s IP address, sent by the browser when the video loads.';
$string['privacy:metadata:videoprovider:playback'] = 'For YouTube and Vimeo videos, the page loads the provider\'s player library, which reads the player\'s position and state in the user\'s browser.';
$string['progresstext'] = 'Viewing time: {$a->minutes} of {$a->required} minutes';
$string['recording'] = 'Recording';
$string['repeatedminutes'] = 'Played again (min)';
$string['repeatviews'] = 'Repeat viewing sessions';
$string['report'] = 'Viewing report';
$string['requiredminutes'] = 'Required viewing time (minutes)';
$string['requiredminutes_help'] = 'How many minutes of viewing time a learner needs for the activity to count as complete: for YouTube and Vimeo videos the time the video plays, for other hosts the time on the page. Leave empty to use the recording duration. It may be shorter than the recording.';
$string['requiredtime'] = 'Required time (minutes)';
$string['requiredtimeneeded'] = 'Enter the required viewing time, or the recording duration.';
$string['requirementmet'] = 'This activity is now complete.';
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
$string['showprogress_desc'] = 'Show learners how much of the video they have watched, what completion needs, and their viewing time';
$string['statuscomplete'] = 'Complete';
$string['statusincomplete'] = 'Incomplete';
$string['syncfailed'] = 'Your progress could not be saved just now. Trying again: please keep this page open.';
$string['syncresumed'] = 'Your progress is being saved again.';
$string['taskcleanupsessions'] = 'Delete ended tracked video viewing sessions';
$string['thresholdchanged'] = 'The percentage required is now {$a->percent}%. {$a->count} learner(s) became complete.';
$string['thresholdcurrent'] = 'Required now';
$string['thresholdexplained'] = 'Change the share of the video learners must play, also after learners have completed the activity and Moodle has locked the completion settings. Completion a teacher set or overrode by hand is left as it is.';
$string['thresholdkeeps'] = '{$a} learner(s) have met the rule and stay complete.';
$string['thresholdnew'] = 'New percentage';
$string['thresholdnew_help'] = 'The share of the video a learner must play for the activity to be complete. Learners who already met the rule stay complete, whatever the new percentage. Learners who have not met it yet are measured against the new percentage at once, so lowering it can complete learners without another visit.';
$string['thresholdnorule'] = 'The watched-percentage completion rule is off for this activity. Switch it on in the activity settings.';
$string['trackedvideo:addinstance'] = 'Add a new tracked video';
$string['trackedvideo:manage'] = 'Change the video embed code of a tracked video';
$string['trackedvideo:managecompletion'] = 'Change the watched percentage a tracked video requires';
$string['trackedvideo:resetprogress'] = 'Reset learners\' viewing time';
$string['trackedvideo:view'] = 'View a tracked video';
$string['trackedvideo:viewreports'] = 'View the viewing report';
$string['trackingnotice'] = 'This activity records how long you have this page open, for activity completion.';
$string['trackingnoticeplayback'] = 'This activity records which parts of the video you play, and how long you have this page open, for activity completion and grading.';
$string['userid'] = 'User ID';
$string['videoreplaced'] = 'The video in this activity has been replaced, so viewing on this page is no longer counted. Reload the page to watch the new video.';
$string['videosettings'] = 'Video';
$string['viewingtime'] = 'Viewing time (minutes)';
$string['views'] = 'Viewing sessions';
$string['viewsexplained'] = 'Viewing sessions are visits in which the video played; playing again after 30 minutes without playback starts a new one. Played (min) is the minutes of the video played, repeats included, in video time (10 minutes at double speed is 10). Full views is that divided by the video\'s length, so 1.5 can mean the whole video once and half of it again. Visits counts every visit to the page, whether the video played or not. A download adds repeat viewing sessions, minutes played again, the first and last viewing and the last visit.';
$string['visits'] = 'Visits';
$string['watchedbar'] = 'Show watched parts in the viewing report';
$string['watchedbar_desc'] = 'The viewing report shows, for each learner, a bar across the video\'s length with the parts they watched filled in, so skipped parts show as gaps.';
$string['watchedbarlabel'] = 'Share of the video watched';
$string['watchedexplained'] = 'Watched (%) is the share of the video each learner has played, each part counted once, as reported by the YouTube or Vimeo player, plus any time counted from the page because the player could not report (see Check). A jump forward is a seek and does not count; playback faster than twice normal speed, and playback reported beyond what the time on the page allows, is not counted.';
$string['watchednone'] = 'Nothing watched yet';
$string['watchedparts'] = 'Watched parts';
$string['watchedpartslabel'] = 'Watched parts: {$a}';
$string['watchedpercent'] = 'Watched (%)';
$string['watchedtext'] = 'Watched: {$a}% of the video';
$string['watchedtime'] = '{$a->watched} of {$a->length} played';
$string['watchpercentnoplayback'] = 'This video\'s host does not report playback, so the share watched cannot be measured. Use the viewing time rule, or a YouTube or Vimeo video.';
$string['watchpercentrange'] = 'Enter a whole number from 1 to 100.';
$string['watchrequirement'] = '{$a->percent}% of the video is needed for completion: {$a->remaining} more to watch.';
$string['watchrequirementmet'] = '{$a}% of the video is needed for completion: reached.';

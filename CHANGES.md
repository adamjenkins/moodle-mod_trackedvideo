# Changes

## Unreleased

- Fixed: replacing the video with a different one kept what learners had watched of the old video, so parts of the new
  video counted as watched. It now starts from zero, and a page still open on the old video says so and stops counting.
  Viewing time, completion and grades already earned are kept, and the grade can rise with the new video. Other embed
  code for the same video changes nothing.
- The settings form says what replacing the video does.
- For other plugins: `api::get_progress()` also gives `revision` (which video it is) and `timefullywatched` (when the
  learner reached 100%), and the event `video_fully_watched` is fired at that moment. For learners who had reached 100%
  before this version the time is unknown and stays empty.

## 0.1.0 (2026-12-24)

First release (beta), for Moodle 5.2 and 5.3. Nothing was released before it, so this describes the plugin as it is.

**The video**

- Shows a YouTube or Vimeo video from its link (an unlisted Vimeo video's privacy code is kept), or any video from
  its iframe embed code. Only the address, title, permissions and proportions of the code are kept, on https hosts
  the administrator allows. The settings form has a preview, which also fills in the length of a YouTube or Vimeo
  video.
- Player size per activity: small, medium, large (the default) or full width.
- Learners continue where they left off (YouTube and Vimeo).

**What counts as viewing**

- For YouTube and Vimeo the player's own reports are the evidence. Each second of the video counts once, at the
  player's speed, and skipping forward counts nothing. Playback beyond what the time on the page allows, or past the
  end of the video, is not counted and is noted for the teacher.
- For other hosts, whose players report nothing, the time the page is open is the measure. Open tabs are not counted
  twice.
- Time on the page alone never completes a YouTube or Vimeo activity. When the player cannot report, that time is
  recorded and noted but counts for nothing, unless the administrator turns on "Use time on the page when the player
  cannot report" (off by default).
- A video playing in a background tab counts as long as its player reports it, unless the administrator turns on
  "Count only while the page is showing" (off by default).

**Completion and grades**

- New activities complete at 65% of the video watched. The other rule is a number of minutes of viewing time. Either
  or both can be used.
- The percentage can be changed from the viewing report after learners have completed (capability
  `mod/trackedvideo:managecompletion`). Learners who met the earlier percentage stay complete, and a lower one
  completes learners at once.
- Optional grade in points: the share of the video watched, or steps such as "10 minutes or more gives 100%".

**What learners see**

- A progress bar, the time played, what is still needed, and the completion status, updated without a reload. The page
  says when progress cannot be saved, tries again, and says when saving works again.

**What teachers see**

- A viewing report with viewing time, share watched, a bar of the parts watched, viewing sessions, minutes played,
  full views, visits, completion status and a Check column. It sorts by any of these except the bar, filters by group
  and completion status, downloads as CSV, and can reset one learner or everyone.
- "Which parts were played": a chart of the average share of each minute of the video played.

**For the site**

- Events when a learner meets the viewing requirement and when the percentage changes, a public API for other plugins,
  backup and restore, course reset and a privacy provider.

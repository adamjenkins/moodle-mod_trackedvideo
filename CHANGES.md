# Tracked video, unreleased (2026120203)

- Page time alone never completes a YouTube or Vimeo activity: "Use time on the page when the player
  cannot report" is now **off** by default. While off, that time is recorded (`unverifiedseconds`) and
  noted in Check, and credits nothing. A setting not yet saved by the administrator counts as its default.
- Playback in a background tab counts when the player reports it: "Count only while the page is showing"
  is now **off** by default.
- New activities complete on "Watch at least this percentage of the video", at **65%** (was the viewing
  time rule; the percentage offered was 90%).
- Staff can paste the link to a Vimeo video (watch, channel, group, showcase and manage links; an unlisted
  video's privacy code is kept) or a YouTube video instead of embed code. The field is now "Video link or
  embed code".
- Player size per activity: small, medium, large (default) or full width; a site setting gives the size
  new activities start with.
- Learner page: a progress bar, the time played of the video's length, what the 65% rule still needs, and
  completion as Moodle has it (overrides included). Heartbeats are retried with growing waits (up to a
  minute) and jitter, sent at once on pause and when the page is hidden; the page says when progress cannot
  be saved, when saving works again, and when the player cannot report.
- Viewing statistics: visits, viewing sessions (a new one after 30 minutes without playback), minutes
  played including repeats and equivalent full views in the report; repeat sessions, minutes played again,
  first and last viewing and last visit in the download.
- The percentage required can be changed from the viewing report after completion has locked the settings
  (new capability `mod/trackedvideo:managecompletion`). Learners keep a completion met at an earlier
  percentage, and the report shows it; a lower percentage completes learners at once. Logged as
  `threshold_changed`.
- "Which parts were played": a chart under the viewing report of the average share of each minute of the
  video played, over all learners and over those who played.

- Viewing time and playback count only while the page is showing on screen (not in a background tab,
  a minimised window or on a locked screen). Site setting, on by default (now off by default, above).
- For YouTube and Vimeo the player's reports are the evidence of viewing: viewing time counts while the
  video plays. Page time corroborates them (playback beyond what it allows is not counted) and is the
  fallback: when the player cannot report during a visit, the time with the page showing counts toward
  viewing time and the share watched, kept apart and noted in the report's Check column. Site setting
  "Use time on the page when the player cannot report", on by default (now off by default, above).
  The page and the viewing report say how time counts.
- Playback is measured at the player's own speed instead of a flat 2x allowance, so short seeks
  forward no longer count as played; the second after a pause is no longer lost.
- The completion requirement reads "Reach N minutes of viewing time" (was "Spend N minutes on the page").

- Playback tracking for YouTube and Vimeo videos: the page reads the player through its API and
  reports which seconds of the video played; each second counts once, and seeking forward counts
  nothing. Page time bounds what is credited: playback reported beyond the time the page was open is
  not counted and is noted in the viewing report's new Check column, as is playback reported past the
  end of the video.
- New completion rule "Watch at least this percentage of the video".
- Optional grade (points), set in the Grade section of the activity settings: the share of the video
  watched (for other hosts the viewing time as a share of the required time), or grade steps, "N
  minutes watched or more gives P% of the grade".
- Viewing report: Watched (%) and Check columns for YouTube and Vimeo videos.
- Page time tracking is unchanged and remains the measure for other hosts.
- YouTube and Vimeo features, each a site setting that is on by default: the activity form reads the video's
  length from the preview; learners continue where they left off; the viewing report shows each learner's
  watched parts as a bar (time ranges in the CSV).

# Tracked video 0.1.0 (2026120100)

First release (alpha) for Moodle 5.2 and 5.3.

- Shows a video from its iframe embed code, rebuilt from the address, title, permissions and
  proportions only, on https hosts the administrator allows; a preview in the settings form.
- Records each learner's time on the activity page through a heartbeat every 15 seconds,
  whether the video plays or not, across visits, without double counting open tabs.
- Completes the activity automatically once the required viewing time is reached (custom
  completion rule), and fires an event for other plugins.
- Viewing report per recording, with group and completion filters, CSV export and reset.
- Backup and restore, course reset, privacy provider.

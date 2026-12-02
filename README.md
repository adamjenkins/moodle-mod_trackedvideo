# Tracked video (mod_trackedvideo)

A Moodle activity that shows an embedded video (the iframe from your video provider) and records
each learner's viewing. For **YouTube and Vimeo** videos it records which parts of the video each
learner plays; for other hosts, how long the activity page is open. The activity is marked complete automatically through
Moodle's standard activity completion (a share of the video watched, the required time on the page,
or both), so course completion, availability conditions and other plugins can use it, and it can
give a grade for the share of the video watched or in steps for the minutes watched.

**The player is the evidence; page time is the fallback and the check.** For YouTube and Vimeo, the
player's reports of playback are the evidence of viewing: viewing time counts while the video plays,
and *Watched (%)* is the share of the video played, each second counted once. *Page time*, the
server's own clock while the page is open, does two other jobs:

- **It corroborates the player.** Playback reported beyond what the time on the page allows, or past
  the end of the video, is not counted, and the viewing report notes it for the teacher to look at.
- **It is the fallback.** When the player cannot report during a visit (its script is blocked by an
  extension or a network filter), the time with the page showing counts instead, toward viewing time
  and the share watched, and the report notes how much came from the fallback. A site setting turns
  the fallback off.

For other hosts, whose players report nothing, page time is the measure. By default time counts only
while the page is showing on screen (a site setting).

## For teachers

- Paste the embed code from the provider (the `<iframe …>` code, or just the player's https
  address), the recording duration and the required viewing time in minutes. The required time
  defaults to the duration. Use **Preview video** to check the code before saving.
- Only the iframe is used. Its address, title, permissions (such as fullscreen) and proportions
  are kept; other code such as wrappers or scripts is discarded. The address must be on a host the
  administrator allows, or the form says which host is not allowed.
- New activities use the completion rule "Spend the required viewing time on the activity page"
  (unless the course or site has completion defaults for this activity type). For YouTube and Vimeo
  videos, "Watch at least this percentage of the video" is also available (with a recording duration).
- **Grade** (optional, points only): the share of the video watched, as points; for videos from other
  hosts, the viewing time as a share of the required time. It needs the recording duration for
  YouTube and Vimeo videos, because the share watched is measured against it (the player's exact
  length replaces it when the two are within a minute). Or, with **Grade by** set to grade steps, a
  share of the grade for each number of minutes watched, the highest step reached counting (for
  example: 5 minutes or more, 50%; 10 minutes or more, 100%); for other hosts the minutes are the
  time on the page. The Grade section is in the activity settings. Grade-based completion works as
  usual.
- **Viewing report** (in the activity's menu): each learner's viewing time, for YouTube and
  Vimeo the share watched and a **Check** note, the required time, completion status (with overrides)
  and last update, including learners with no time yet. *Check* notes playback reported beyond what
  the time on the page allows or past the end of the video, and time counted from the page because the
  player could not report (from one minute). Both have ordinary
  causes (an extension blocking the player's reports, a dropped connection); a note is a reason to
  look, not a conclusion.
  Filter by group and completion status; download as CSV. Teachers with the capability can reset
  one learner's time, or everyone's.
- Changing the video or the required time keeps existing time. Learners who already met the
  requirement stay complete; learners whose time meets a lowered requirement become complete. The
  settings form warns when learners have time, and links to the report for resets.

## For learners

Time is recorded only for learners: users actively enrolled with `moodle/course:isincompletionreports`
(students, by default), logged in as themselves. Guests, teachers previewing the page and anyone using
"Log in as" are not tracked; staff see a note saying so.

The page shows "Viewing time: 10 of 45 minutes" and the status, unless the teacher hides it, and
explains that the time the page is open is recorded for completion.

## For administrators

**Site administration > Plugins > Activity modules > Tracked video > Allowed video hosts**: one host
per line (`www.youtube.com`), or `*.example.com` for every subdomain. https only. The default list
is `www.youtube.com`, `www.youtube-nocookie.com` and `player.vimeo.com`. Removing a host stops its
videos from showing on existing activities. Also check that the provider allows framing by your
site and that your site's Content-Security-Policy (if any) allows the host in `frame-src`.

**Count only while the page is showing** (same page, on by default): no viewing time or playback is
counted while the activity page is in a background tab, the window is minimised or the screen is locked.
Applies to every host.

**YouTube and Vimeo features** (same page), each on by default and each can be switched off:

- *Use time on the page when the player cannot report*: when the player's script cannot be loaded during a
  visit, the time with the page showing counts instead, toward viewing time and the share watched (noted in
  Check). While off, nothing is counted for such a visit.

- *Read the video length automatically*: the preview in the activity settings reports the video's length and
  fills an empty recording duration (a typed duration is never replaced).
- *Continue where learners left off*: a returning learner's video starts where they left off (YouTube's
  `start` parameter, Vimeo's `#t=`), unless they were within 15 seconds of the end or 10 of the start. While
  off, positions are not recorded.
- *Show watched parts in the viewing report*: a bar per learner across the video's length, watched parts
  filled and skipped parts as gaps (text for screen readers, time ranges in the CSV).

## How playback is counted (YouTube and Vimeo)

- The page loads the provider's player library (`https://www.youtube.com/iframe_api`, or
  `https://player.vimeo.com/api/player.js` through RequireJS) and reads the player's position and
  speed about once a second. A forward move no larger than the time since the last reading allows at
  the player's speed (at most 2x, with a quarter's margin and 0.75 s of slack) counts as played; a
  larger jump is a seek and counts nothing. For YouTube the iframe address
  gets `enablejsapi=1` and the site's origin.
- The played ranges (whole seconds) go to the server with the next heartbeat. The server keeps one
  bit per second of the video, so replays count once. One heartbeat may credit at most twice the
  seconds since the previous heartbeat of that page (capped at 75, as page time is) plus 5; the rest
  is not credited and is added up as *excess*, shown in the report's Check column from one minute.
- If the player library cannot load (blocked, offline), the time with the page showing is counted for
  that visit as the fallback (unless switched off): stored apart as `fallbackseconds`, added to the
  played seconds for the share watched, completion and the grade, and noted in Check. A heartbeat that
  reports playback cannot also claim the fallback.
- The share watched is measured against the teacher's recording duration, or the player's exact
  length when it is within a minute of it; a learner's browser cannot set the length on its own.

## How time is counted

- The page starts a session and sends a heartbeat every 15 seconds. The server credits the time
  since the previous heartbeat, using its own clock. The page also says how many of those seconds
  counted (showing on screen; for YouTube and Vimeo, the video playing, or the fallback) and how many
  of them were fallback; the server credits no more than that, and never more than its own clock allows.
- A gap is credited for at most 75 seconds (15 s cadence plus 60 s tolerance, because browsers
  throttle timers in hidden tabs to about one a minute). Time while a device sleeps, the network is
  down or a browser stops a background tab is not recorded beyond that bound.
- Two tabs or devices open at once credit wall-clock time once; retried or replayed heartbeats
  credit nothing. A last heartbeat is attempted when the page closes but is not relied on.
- Leaving the page ends the visit; coming back continues from the stored total.
- **Whether the page is showing and whether the video plays are measured by the page.** They can only lower
  what the server credits: a browser that ignores them is credited no more than the server's own clock
  allows. A browser claiming the fallback gets page time, and the report shows it as such.
- **No video, no time.** When the page cannot show the video (its host was removed from the allowed list, or
  the embed code is invalid), no time is counted: the page sends no heartbeat and the server refuses to credit
  any. Learners see that the recording is unavailable and their time is not being counted; teachers who can
  edit the activity see the reason on the page and in the viewing report. Time already recorded is kept. A
  video that fails inside the provider's player is not detected: the plugin never looks inside the iframe.

## For developers

- `\mod_trackedvideo\api::get_progress(int $cmid, int $userid): ?stdClass` returns `totalseconds`,
  `requiredseconds`, `met`, `timereached` and `lastupdate` (null if the cm is not a tracked video), and the
  playback fields `tracksplayback`, `watchedseconds`, `fallbackseconds`, `watchedpercent` (played and
  fallback seconds as a share of the video), `watchmet`, `timewatched`, `playedseconds`, `excessseconds`,
  `lastposition` and `complete` (every completion rule that is on is met).
- `\mod_trackedvideo\event\viewing_requirement_met` fires once per learner when the requirement is
  first met (`relateduserid`, `other.totalseconds`, `other.requiredseconds`), followed by core's
  `course_module_completion_updated` when the completion rule is in use.
- Resetting a learner's time on the report recalculates their completion: core fires
  `course_module_completion_updated` with the incomplete state. Core requires every completion rule, so this
  happens even when "view" is also a rule; only a completion a teacher overrode is kept. A course reset deletes viewing time only; completion is cleared by the
  course reset's own completion option.

## Capabilities

| Capability | Default roles | What it allows |
|---|---|---|
| `mod/trackedvideo:addinstance` | editing teacher, manager | Add the activity |
| `mod/trackedvideo:view` | guest, student, teachers, manager | View it (only learners' time is recorded) |
| `mod/trackedvideo:viewreports` | teachers, manager | The viewing report and CSV |
| `mod/trackedvideo:manage` | editing teacher, manager | Change the embed code of an existing activity |
| `mod/trackedvideo:resetprogress` | editing teacher, manager | Reset viewing time |

## Requirements

Moodle 5.2 or 5.3.

## Licence

GNU GPL v3 or later. 2026 Adam Jenkins <adam@wisecat.net>.

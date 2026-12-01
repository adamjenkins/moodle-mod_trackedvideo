# Tracked video (mod_trackedvideo)

A Moodle activity that shows an embedded video (the iframe from your video provider) and records
how long each learner has the activity page open. Once a learner's time reaches the required
viewing time, the activity is marked complete automatically through Moodle's standard activity
completion, so course completion, availability conditions and other plugins can use it.

**What is measured is page time, not playback.** Time counts while the page is open, whether the
video is playing, paused or never started. Nothing inspects the player.

## For teachers

- Paste the embed code from the provider (the `<iframe …>` code, or just the player's https
  address), the recording duration and the required viewing time in minutes. The required time
  defaults to the duration. Use **Preview video** to check the code before saving.
- Only the iframe is used. Its address, title, permissions (such as fullscreen) and proportions
  are kept; other code such as wrappers or scripts is discarded. The address must be on a host the
  administrator allows, or the form says which host is not allowed.
- New activities use the completion rule "Spend the required viewing time on the activity page"
  (unless the course or site has completion defaults for this activity type).
- **Viewing report** (in the activity's menu): each learner's viewing time (page time), the required
  time, completion status (with overrides) and last update, including learners with no time yet.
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

## How time is counted

- The page starts a session and sends a heartbeat every 15 seconds. The server credits the time
  since the previous heartbeat, using its own clock; the page sends no times or totals.
- A gap is credited for at most 75 seconds (15 s cadence plus 60 s tolerance, because browsers
  throttle timers in hidden tabs to about one a minute). Time while a device sleeps, the network is
  down or a browser stops a background tab is not recorded beyond that bound.
- Two tabs or devices open at once credit wall-clock time once; retried or replayed heartbeats
  credit nothing. A last heartbeat is attempted when the page closes but is not relied on.
- Leaving the page ends the visit; coming back continues from the stored total.
- **No video, no time.** When the page cannot show the video (its host was removed from the allowed list, or
  the embed code is invalid), no time is counted: the page sends no heartbeat and the server refuses to credit
  any. Learners see that the recording is unavailable and their time is not being counted; teachers who can
  edit the activity see the reason on the page and in the viewing report. Time already recorded is kept. A
  video that fails inside the provider's player is not detected: the plugin never looks inside the iframe.

## For developers

- `\mod_trackedvideo\api::get_progress(int $cmid, int $userid): ?stdClass` returns `totalseconds`,
  `requiredseconds`, `met`, `timereached` and `lastupdate` (null if the cm is not a tracked video).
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

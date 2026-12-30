# Changelog

## [Unreleased]

- Fixed: replacing the video kept what learners had watched of the old one. The new video starts from zero; viewing
  time, completion and grades already earned are kept.
- `api::get_progress()` gives `revision` and `timefullywatched`; new event `video_fully_watched`.

## [0.1.0] - 2026-12-24

First release (beta) for Moodle 5.2 and 5.3. Details are in CHANGES.md.

- YouTube and Vimeo videos from a link, or any video from its iframe code, on hosts the administrator allows.
- YouTube and Vimeo viewing is measured by what the player reports, checked against the time on the page; other hosts by
  the time on the page.
- Completion by share watched (65% for new activities) or minutes of viewing time; optional grade by share or in steps.
- The percentage required can be changed from the report after learners have completed.
- Learner progress bar with saving status, and resuming where the learner left off.
- Viewing report with sortable columns, watched parts, a Check column, a chart, filters, CSV and reset.
- Public API and events, backup and restore, course reset, privacy provider.

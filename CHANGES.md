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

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
 * A lock factory that never grants a lock, to test what happens when another request holds one.
 *
 * @package    mod_trackedvideo
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Lock factory whose locks are always taken (set as $CFG->lock_factory in a test).
 *
 * @package    mod_trackedvideo
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_trackedvideo_busy_lock_factory implements \core\lock\lock_factory {
    /**
     * Constructor.
     *
     * @param string $type Lock type.
     */
    public function __construct($type) {
    }

    /**
     * Timeouts are supported.
     *
     * @return bool
     */
    public function supports_timeout() {
        return true;
    }

    /**
     * Auto release is supported.
     *
     * @return bool
     */
    public function supports_auto_release() {
        return true;
    }

    /**
     * Always available.
     *
     * @return bool
     */
    public function is_available() {
        return true;
    }

    /**
     * Never grants the lock.
     *
     * @param string $resource Resource.
     * @param int $timeout Timeout.
     * @param int $maxlifetime Lifetime.
     * @return bool
     */
    public function get_lock($resource, $timeout, $maxlifetime = 86400) {
        return false;
    }

    /**
     * Nothing to release.
     *
     * @param \core\lock\lock $lock Lock.
     * @return bool
     */
    public function release_lock(\core\lock\lock $lock) {
        return true;
    }
}

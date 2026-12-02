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

namespace mod_trackedvideo\local;

/**
 * Tests for grade steps: reading the form's rows, storing them and the share of the grade for a time.
 *
 * @package    mod_trackedvideo
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(gradesteps::class)]
final class gradesteps_test extends \basic_testcase {
    public function test_form_rows_are_cleaned_and_sorted(): void {
        // Rows out of order, a blank row, an invalid row and a repeated time (the larger share is kept).
        $steps = gradesteps::from_form(['10', '', '5', 'x', '0', '10'], ['100', '', '50', '20', '30', '80']);
        $this->assertSame([[300, 50], [600, 100]], $steps);
        $this->assertSame('[[300,50],[600,100]]', gradesteps::encode($steps));
        $this->assertSame($steps, gradesteps::decode(gradesteps::encode($steps)));
        $this->assertNull(gradesteps::encode([]));
    }

    public function test_stored_values_are_checked_when_read(): void {
        $this->assertSame([], gradesteps::decode(null));
        $this->assertSame([], gradesteps::decode('not json'));
        $this->assertSame([[60, 10]], gradesteps::decode('[[60,10],[30,20],[120,101],"x",[1]]'));
    }

    public function test_the_highest_step_reached_gives_the_share(): void {
        $steps = [[300, 50], [600, 100]];
        $this->assertSame(0, gradesteps::percent($steps, 0));
        $this->assertSame(0, gradesteps::percent($steps, 299));
        $this->assertSame(50, gradesteps::percent($steps, 300));
        $this->assertSame(50, gradesteps::percent($steps, 599));
        $this->assertSame(100, gradesteps::percent($steps, 600));
        $this->assertSame(100, gradesteps::percent($steps, 5000));
        $this->assertSame(0, gradesteps::percent([], 5000));
    }
}

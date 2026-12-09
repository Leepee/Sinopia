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

namespace mod_sinopia;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_sinopia\privacy\provider;

/**
 * Privacy provider tests.
 *
 * @package    mod_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_sinopia\privacy\provider
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_sinopia\privacy\provider::class)]
final class privacy_provider_test extends \core_privacy\tests\provider_testcase {
    /**
     * View records are found, exported and deleted.
     */
    public function test_views(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $user1 = $gen->create_and_enrol($course, 'student');
        $user2 = $gen->create_and_enrol($course, 'student');
        $sinopia = $gen->create_module('sinopia', ['course' => $course->id]);
        $context = \context_module::instance($sinopia->cmid);
        foreach ([$user1, $user2] as $user) {
            $DB->insert_record('sinopia_views', (object) ['sinopiaid' => $sinopia->id, 'userid' => $user->id,
                'firstviewed' => 1000, 'lastviewed' => 2000, 'viewcount' => 3]);
        }

        $contextlist = provider::get_contexts_for_userid($user1->id);
        $this->assertEquals([$context->id], $contextlist->get_contextids());

        $userlist = new userlist($context, 'mod_sinopia');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$user1->id, $user2->id], $userlist->get_userids());

        provider::export_user_data(new approved_contextlist($user1, 'mod_sinopia', [$context->id]));
        $data = writer::with_context($context)->get_data([]);
        $this->assertEquals(3, $data->viewcount);

        provider::delete_data_for_user(new approved_contextlist($user1, 'mod_sinopia', [$context->id]));
        $this->assertFalse($DB->record_exists('sinopia_views', ['userid' => $user1->id]));
        $this->assertTrue($DB->record_exists('sinopia_views', ['userid' => $user2->id]));

        provider::delete_data_for_users(new approved_userlist($context, 'mod_sinopia', [$user2->id]));
        $this->assertFalse($DB->record_exists('sinopia_views', ['userid' => $user2->id]));

        $DB->insert_record('sinopia_views', (object) ['sinopiaid' => $sinopia->id, 'userid' => $user1->id,
            'firstviewed' => 1000, 'lastviewed' => 2000, 'viewcount' => 1]);
        provider::delete_data_for_all_users_in_context($context);
        $this->assertSame(0, $DB->count_records('sinopia_views'));
    }
}

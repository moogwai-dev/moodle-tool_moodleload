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
 * Admin settings page for tool_moodleload.
 *
 * Adds a single "Moodle Load Monitor" node under
 *   Site administration → Plugins → Admin tools.
 *
 * @package   tool_moodleload
 * @copyright 2026 Valery Fremaux <valery.fremaux@gmail.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/*
 * $hassiteconfig is set by Moodle's admin settings framework before this file
 * is included; only add settings when the current user is a site admin.
 */
if ($hassiteconfig) {
    $settings = new admin_settingpage(
        'tool_moodleload',
        new lang_string('settings', 'tool_moodleload')
    );

    // CPU snapshot cache TTL.
    $settings->add(new admin_setting_configtext(
        'tool_moodleload/cache_ttl',
        new lang_string('cache_ttl', 'tool_moodleload'),
        new lang_string('cache_ttl_desc', 'tool_moodleload'),
        5, // Default: 5 seconds.
        PARAM_INT   // Validate as a positive integer.
    ));

    // Load authorization (handshake answered to MoodleLoad before any load test).
    $settings->add(new admin_setting_heading(
        'tool_moodleload/loadauthheading',
        new lang_string('loadauthheading', 'tool_moodleload'),
        new lang_string('loadauthheading_desc', 'tool_moodleload')
    ));

    $settings->add(new admin_setting_configcheckbox(
        'tool_moodleload/allowload',
        new lang_string('allowload', 'tool_moodleload'),
        new lang_string('allowload_desc', 'tool_moodleload'),
        1
    ));

    $settings->add(new admin_setting_configtext(
        'tool_moodleload/maxload',
        new lang_string('maxload', 'tool_moodleload'),
        new lang_string('maxload_desc', 'tool_moodleload'),
        0,
        PARAM_INT
    ));

    $settings->add(new admin_setting_configtext(
        'tool_moodleload/allowedhours',
        new lang_string('allowedhours', 'tool_moodleload'),
        new lang_string('allowedhours_desc', 'tool_moodleload'),
        '',
        '/^\s*(\d{1,2}\s*-\s*\d{1,2}\s*(,\s*\d{1,2}\s*-\s*\d{1,2}\s*)*)?$/'
    ));

    // MoodleLoad front end (engine status view).
    $settings->add(new admin_setting_configtext(
        'tool_moodleload/frontendurl',
        new lang_string('frontendurl', 'tool_moodleload'),
        new lang_string('frontendurl_desc', 'tool_moodleload'),
        '',
        PARAM_URL
    ));

    $settings->add(new admin_setting_configpasswordunmask(
        'tool_moodleload/token',
        new lang_string('token', 'tool_moodleload'),
        new lang_string('token_desc', 'tool_moodleload'),
        ''
    ));

    $settings->add(new admin_setting_configtext(
        'tool_moodleload/timeout',
        new lang_string('timeout', 'tool_moodleload'),
        new lang_string('timeout_desc', 'tool_moodleload'),
        10,
        PARAM_INT
    ));

    // Optional HTTP authentication of the front end (protected preprod, etc.).
    $settings->add(new admin_setting_heading(
        'tool_moodleload/httpauthheading',
        new lang_string('httpauthheading', 'tool_moodleload'),
        new lang_string('httpauthheading_desc', 'tool_moodleload')
    ));

    $settings->add(new admin_setting_configtext(
        'tool_moodleload/httpauthuser',
        new lang_string('httpauthuser', 'tool_moodleload'),
        new lang_string('httpauthuser_desc', 'tool_moodleload'),
        '',
        PARAM_RAW_TRIMMED
    ));

    $settings->add(new admin_setting_configpasswordunmask(
        'tool_moodleload/httpauthpassword',
        new lang_string('httpauthpassword', 'tool_moodleload'),
        new lang_string('httpauthpassword_desc', 'tool_moodleload'),
        ''
    ));

    $settings->add(new admin_setting_configselect(
        'tool_moodleload/httpauthmethod',
        new lang_string('httpauthmethod', 'tool_moodleload'),
        new lang_string('httpauthmethod_desc', 'tool_moodleload'),
        'basic',
        [
            'basic' => new lang_string('httpauthmethod_basic', 'tool_moodleload'),
            'digest' => new lang_string('httpauthmethod_digest', 'tool_moodleload'),
            'any' => new lang_string('httpauthmethod_any', 'tool_moodleload'),
        ]
    ));

    // Technical environment shared with MoodleLoad for the analysis of load tests (all disabled by default).
    $settings->add(new admin_setting_heading(
        'tool_moodleload/envshareheading',
        new lang_string('envshareheading', 'tool_moodleload'),
        new lang_string(
            'envshareheading_desc',
            'tool_moodleload',
            (new moodle_url('/admin/tool/moodleload/environment.php'))->out(false)
        )
    ));
    foreach (\tool_moodleload\environment::CATEGORIES as $category) {
        $settings->add(new admin_setting_configcheckbox(
            'tool_moodleload/envshare_' . $category,
            new lang_string('envshare_' . $category, 'tool_moodleload'),
            new lang_string('envshare_' . $category . '_desc', 'tool_moodleload'),
            0
        ));
    }

    // Profiling runs shared with MoodleLoad (both disabled by default, the call graphs need the runs list).
    $settings->add(new admin_setting_heading(
        'tool_moodleload/profilingshareheading',
        new lang_string('profilingshareheading', 'tool_moodleload'),
        new lang_string(
            'profilingshareheading_desc',
            'tool_moodleload',
            (new moodle_url('/admin/settings.php', ['section' => 'profiling']))->out(false)
        )
    ));
    $settings->add(new admin_setting_configcheckbox(
        'tool_moodleload/profilingshare',
        new lang_string('profilingshare', 'tool_moodleload'),
        new lang_string('profilingshare_desc', 'tool_moodleload'),
        0
    ));
    $settings->add(new admin_setting_configcheckbox(
        'tool_moodleload/profilingsharedata',
        new lang_string('profilingsharedata', 'tool_moodleload'),
        new lang_string('profilingsharedata_desc', 'tool_moodleload'),
        0
    ));
    $settings->hide_if('tool_moodleload/profilingsharedata', 'tool_moodleload/profilingshare');

    // Register the settings page in the admin tree.
    $ADMIN->add('tools', $settings);

    /*
     * Engine and injectors status view (site administrators only, see view.php),
     * listed under Site administration > Development, next to the other test tools.
     */
    $ADMIN->add('development', new admin_externalpage(
        'tool_moodleload_status',
        new lang_string('statuslink', 'tool_moodleload'),
        new moodle_url('/admin/tool/moodleload/view.php'),
        'moodle/site:config'
    ));

    // Preview of the technical environment that can be shared with MoodleLoad.
    $ADMIN->add('development', new admin_externalpage(
        'tool_moodleload_environment',
        new lang_string('envpreview', 'tool_moodleload'),
        new moodle_url('/admin/tool/moodleload/environment.php'),
        'moodle/site:config'
    ));

    // Host metrics dashboard (CPU, memory, load, network), next to the status view.
    $ADMIN->add('development', new admin_externalpage(
        'tool_moodleload_dashboard',
        new lang_string('dashboardlink', 'tool_moodleload'),
        new moodle_url('/admin/tool/moodleload/index.php'),
        'tool/moodleload:readmetrics'
    ));
}

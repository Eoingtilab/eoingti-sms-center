<?php
/**
 * Plugin Name: 어잉티 문자관리
 * Description: NHN Cloud SMS·LMS, 주소록, 명단 가져오기 및 발송 결과 관리.
 * Version: 1.1.0
 * Author: EOINGTI Lab (어잉티연구소)
 * Author URI: https://eoingti.com/
 * Plugin URI: https://github.com/Eoingtilab/eoingti-sms-center
 * Update URI: https://github.com/Eoingtilab/eoingti-sms-center
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Text Domain: eoingti-sms-center
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

namespace Eoingti\SmsCenter;

defined('ABSPATH') || exit;

const VERSION = '1.1.0';
const OPTION = 'eoingti_sms_settings';
const MAINTENANCE = 'eoingti_sms_maintenance';

require_once __DIR__.'/includes/nhn-provider.php';
require_once __DIR__.'/includes/recipient-file.php';
require_once __DIR__.'/includes/storage.php';
require_once __DIR__.'/includes/connection-import.php';

register_activation_hook(__FILE__, __NAMESPACE__.'\activate');
register_deactivation_hook(__FILE__, __NAMESPACE__.'\deactivate');
add_action(MAINTENANCE, __NAMESPACE__.'\cleanup');

require_once __DIR__.'/includes/diagnostics.php';
(new Diagnostics(__FILE__))->register();

if (is_admin()) {
    require_once __DIR__.'/includes/admin-ui.php';
    require_once __DIR__.'/includes/admin.php';
    (new Admin(__FILE__))->register();
}

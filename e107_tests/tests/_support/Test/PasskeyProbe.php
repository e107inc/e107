<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace Test;

/**
 * The probe a test of passkeys in the suites' site installs, once the passkey and user_session tables exist.
 *
 * Its actions: act=forget&user=N removes a member's passkeys; act=count&user=N counts them; act=used&user=N counts those with a last-used time; act=sessions&user=N counts the member's sign-in records; act=address names the Host it was asked at followed by the site's path, e_HTTP.
 */
final class PasskeyProbe
{
	/**
	 * @param string $fixture the test that installs it
	 * @return string
	 */
	public static function source($fixture)
	{
		return str_replace('{{FIXTURE}}', $fixture, <<<'PHP'
<?php
// Fixture for {{FIXTURE}}.
$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');

$db = e107::getDb();
$user = isset($_GET['user']) ? (int) $_GET['user'] : 0;

switch(isset($_GET['act']) ? $_GET['act'] : '')
{
	case 'forget':
		if($db->isTable('passkey'))
		{
			$db->createQueryBuilder()->delete('passkey')->where('passkey_user_id', $user)->execute();
		}
		echo "PROBE_OK forget\n";
		break;

	case 'count':
		echo "PROBE_OK count ", (int) $db->createQueryBuilder()->selectCount()->from('passkey')->where('passkey_user_id', $user)->fetchOne(), "\n";
		break;

	case 'used':
		echo "PROBE_OK used ", (int) $db->createQueryBuilder()->selectCount()->from('passkey')->where('passkey_user_id', $user)->where('passkey_last_used', '>', 0)->fetchOne(), "\n";
		break;

	case 'sessions':
		echo "PROBE_OK sessions ", (int) $db->createQueryBuilder()->selectCount()->from('user_session')->where('user_session_user', $user)->fetchOne(), "\n";
		break;

	case 'address':
		echo "PROBE_OK address ", isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '', e_HTTP, "\n";
		break;

	default:
		echo "unknown action\n";
}
PHP
		);
	}
}

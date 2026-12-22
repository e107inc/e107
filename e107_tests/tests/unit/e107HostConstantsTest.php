<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

/**
 * What {@see e_DOMAIN} and {@see e_SUBDOMAIN} hold at each kind of address a site is opened by (#7523).
 */
class e107HostConstantsTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;

	/**
	 * @dataProvider addresses
	 * @param string $host the request's Host header
	 * @param string|false $domain
	 * @param string|false $subdomain
	 */
	public function testOnlyANameHasALanguageSubdomain($host, $domain, $subdomain)
	{
		self::assertSame(array($domain, $subdomain), $this->hostConstantsAt($host));
	}

	/**
	 * @return array[]
	 */
	public function addresses()
	{
		return array(
			'a name'                                    => array('example.com', 'example.com', false),
			'a name under www, and a port'              => array('www.example.com:8080', 'example.com', false),
			'a language subdomain'                      => array('fr.example.com', 'example.com', 'fr'),
			'an IPv4 address'                           => array('10.0.0.5', false, false),
			'an IPv4 address of two digits, and a port' => array('10.0.0.5:8080', '10.0.0.5', false),
			'an IPv6 address and a port'                => array('[::1]:8080', '[::1]', false),
		);
	}

	/**
	 * @param string $host
	 * @return array e_DOMAIN and e_SUBDOMAIN
	 */
	private function hostConstantsAt($host)
	{
		$root = rtrim(APP_PATH, '/\\');

		$php = "\$_SERVER['HTTP_HOST'] = ".var_export($host, true)."; "
			."\$_SERVER['SERVER_NAME'] = ".var_export(preg_replace('/:\d+$/', '', $host), true)."; "
			."define('e107_INIT', true); "
			."define('e_HANDLER', ".var_export($root.'/e107_handlers/', true)."); "
			."require ".var_export($root.'/e107_handlers/core_functions.php', true)."; "
			."require ".var_export($root.'/e107_handlers/e107_class.php', true)."; "
			."e107::getInstance()->set_constants(); "
			."echo json_encode(array(e_DOMAIN, e_SUBDOMAIN)), \"\\n\";";

		list($lines, $status) = $this->runInCli($php, '-d display_errors=1 -d log_errors=0 -d error_reporting='.(E_ALL & ~E_DEPRECATED));

		self::assertSame(0, $status, "the probe exited with status $status:\n".implode("\n", $lines));
		self::assertCount(1, $lines, "the probe raised a diagnostic:\n".implode("\n", $lines));

		return json_decode($lines[0]);
	}
}

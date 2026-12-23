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
 * Covers {@see e107::filter_request()}, which runs over every POSTed value and the query string before any page code does.
 */
class e107FilterRequestTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;

	const LET_THROUGH = '@@LET_THROUGH@@';

	/**
	 * @dataProvider ordinaryTextProvider
	 */
	public function testOrdinaryTextIsLetThrough($text, $key, $type)
	{
		list($output) = $this->runInBootedCli("e107::filter_request(".var_export($text, true).", ".var_export($key, true).", ".var_export($type, true)."); echo '".self::LET_THROUGH."';");
		$printed = implode("\n", $output);

		self::assertStringContainsString(self::LET_THROUGH, $printed,
			"the child ended before the text was let through, so the filter refused it or the boot failed:\n".$printed);
	}

	public function ordinaryTextProvider()
	{
		$prose = array(
			'wget in a translation'                => 'Com wget em vez de curl',
			'curl -o in download instructions'     => 'Download it with curl -o e107.zip followed by the address.',
			'lwp-download in an install note'      => 'Install lwp-download from libwww-perl.',
			'onmouseover in a JavaScript tutorial' => 'Set onmouseover on the link to show the tooltip.',
			'phpinfo() in a support answer'        => 'Call phpinfo() to see your settings.',
			'document.cookie in a tutorial'        => 'Read document.cookie to see what is stored.',
			'system( in a manual reference'        => 'Check the file system(s); see the manual (chapter 3).',
			'<body/onload in a security write-up'  => 'The XSS cheat sheet lists <body/onload among its vectors.',
		);

		$rows = array();

		foreach($prose as $name => $text)
		{
			$rows['posted '.$name] = array($text, 'body', '_POST');
			$rows['queried '.$name] = array($text, 'QUERY_STRING', '_SERVER');
		}

		$rows['posted php-bug 53632 number inside [code]'] = array('[code]2.2250738585072011e-308[/code]', 'body', '_POST');
		$rows['posted php-bug 53632 number inside the second [code]'] = array("[CODE]a\n[/code] b [code]2.2250738585072011e-308\n[/Code] c [code]", 'body', '_POST');

		return $rows;
	}

	public function testAPostedNumberPhpCannotReadIsRefusedOutsideACodeBlock()
	{
		foreach(array('2.2250738585072011e-308', '[code]a[/code]2.2250738585072011e-308[/code]', '[code]2.2250738585072011e-308', '[code=c]2.2250738585072011e-308[/code]') as $text)
		{
			list($output) = $this->runInBootedCli("e107::filter_request(".var_export($text, true).", 'body', '_POST'); echo '".self::LET_THROUGH."';");

			self::assertStringNotContainsString(self::LET_THROUGH, implode("\n", $output), $text);
		}
	}

	public function testAPostedTextIsReadInStepWithItsLength()
	{
		$restore = ini_set('pcre.jit', '0');
		$before = getrusage();

		e107::filter_request(str_repeat('[code]', 25600), 'body', '_POST');

		$after = getrusage();
		ini_set('pcre.jit', (string) $restore);
		self::assertLessThan(3, $after['ru_utime.tv_sec'] - $before['ru_utime.tv_sec']);
	}
}

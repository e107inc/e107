<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace e107\Admin;

use e107\User\SignInMethodHealth;

class SignInMethodNoticeTest extends \Codeception\Test\Unit
{
	const LOST = 'this server could not run that method';

	const ADMITS = 'people sign in with the last password this site stored for them';

	const REFUSES = 'Nobody can sign in with a password until this is fixed';

	protected function _before()
	{
		\e107::includeLan(e_LANGUAGEDIR.'English/admin/lan_admin.php');
	}

	/**
	 * @return array[] both methods, "Failed connection action", the constants for LDAP's and RADIUS's states, and which effect the warnings name
	 */
	public function lostMethodsProvider()
	{
		return array(
			'never worked' => array('ldap', 'none', 0, 'ADMITS', null, self::ADMITS),
			'never worked, e107 second' => array('ldap', 'e107', 0, 'ADMITS', null, self::ADMITS),
			'never worked, a working second' => array('ldap', 'radius', 0, 'ADMITS', 'WORKS', null),
			'never worked, a second nobody signed in with yet' => array('ldap', 'radius', 0, 'ADMITS', null, null),
			'never worked, itself second' => array('ldap', 'ldap', 0, 'ADMITS', null, self::ADMITS),
			'never worked, nor did the second' => array('ldap', 'radius', 0, 'ADMITS', 'ADMITS', self::ADMITS),
			'never worked, the second did, set to fail' => array('ldap', 'radius', 0, 'ADMITS', 'REFUSES', self::REFUSES),
			'never worked, the second did, set to go on' => array('ldap', 'radius', 1, 'ADMITS', 'REFUSES', self::REFUSES),
			'worked, set to fail' => array('ldap', 'none', 0, 'REFUSES', null, self::REFUSES),
			'worked, set to go on' => array('ldap', 'none', 1, 'REFUSES', null, self::ADMITS),
			'worked, set to go on to itself' => array('ldap', 'ldap', 1, 'REFUSES', null, self::REFUSES),
			'worked, as did the second, set to go on' => array('ldap', 'radius', 1, 'REFUSES', 'REFUSES', self::REFUSES),
			'worked, the second did not, set to go on' => array('ldap', 'radius', 1, 'REFUSES', 'ADMITS', self::ADMITS),
			'worked, set to go on to a working second' => array('ldap', 'radius', 1, 'REFUSES', 'WORKS', null),
			'second to stored passwords' => array('e107', 'ldap', 0, 'REFUSES', null, null),
		);
	}

	/**
	 * @dataProvider lostMethodsProvider
	 */
	public function testALostMethodsWarningNamesTheEffectOnSignIns($primary, $secondary, $noConnection, $ldap, $radius, $effect)
	{
		$messages = $this->messages($primary, $secondary, $noConnection, $ldap, $radius);

		self::assertCount(in_array($radius, array('ADMITS', 'REFUSES'), true) ? 2 : 1, $messages);
		self::assertStringContainsString("<b>ldap</b> extension", $messages[0]);
		self::assertStringContainsString("alt_auth/alt_auth_conf.php'", $messages[0]);

		foreach($messages as $message)
		{
			self::assertStringContainsString(self::LOST, $message);
			self::assertSame($effect === self::ADMITS, strpos($message, self::ADMITS) !== false, $message);
			self::assertSame($effect === self::REFUSES, strpos($message, self::REFUSES) !== false, $message);
		}
	}

	public function testALostSecondMethodMattersWhereTheWorkingFirstOneGoesOnAfterRejecting()
	{
		$goesOn = $this->messages('ldap', 'radius', 0, 'WORKS', 'ADMITS', 1);
		self::assertCount(1, $goesOn);
		self::assertStringContainsString(self::ADMITS, $goesOn[0]);

		$stops = $this->messages('ldap', 'radius', 0, 'WORKS', 'ADMITS', 0);
		self::assertCount(1, $stops);
		self::assertStringNotContainsString(self::ADMITS, $stops[0]);

		$refuses = $this->messages('ldap', 'radius', 0, 'WORKS', 'REFUSES', 1);
		self::assertCount(1, $refuses);
		self::assertStringNotContainsString(self::REFUSES, $refuses[0]);
	}

	public function testAWorkingMethodAndOneNoLongerChosenGiveNoWarning()
	{
		self::assertSame(array(), $this->messages('ldap', 'none', 0, 'WORKS', null));
		self::assertSame(array(), $this->messages('ldap', 'none', 0, null, null));
		self::assertSame(array(), $this->messages('e107', 'none', 0, 'REFUSES', null));
	}

	private function messages($primary, $secondary, $noConnection, $ldap, $radius, $rejection = 0)
	{
		$states = array('ldap' => $ldap, 'radius' => $radius);
		$health = $this->createMock(SignInMethodHealth::class);
		$health->method('stateOf')->willReturnCallback(function($method) use ($states)
		{
			return isset($states[$method]) ? constant(SignInMethodHealth::class.'::'.$states[$method]) : null;
		});

		$pref = array('auth_method' => $primary, 'auth_method2' => $secondary, 'auth_noconn' => $noConnection, 'auth_badpassword' => $rejection);
		$notice = new SignInMethodNotice($health, $pref, \e107::getParser());

		return $notice->messages();
	}
}

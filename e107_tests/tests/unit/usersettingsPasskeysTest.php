<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

use e107\Passkey\Passkeys;
use Test\SoftwareAuthenticator;

/**
 * The Passkeys row on a member's settings page, and the settings page while passkeys are switched off.
 */
class usersettingsPasskeysTest extends \Test\Unit
{
	use \Test\PasskeyFixtures;

	const SERVICE = 'core/e107/passkeys';

	const USER_EXTENDED = 'core/e107/singleton/e107_user_extended';

	/** @var string[] core's settings template packs, as folders under e107_core/templates/ */
	private static $packs = array('', 'bootstrap4/', 'legacy/');

	/** @var usersettings_shortcodes */
	private $sc;

	/** @var callable */
	private $restorePrefs;

	/** @var e107_user_extended */
	private $sharedUserExtended;

	/** @var array[] */
	private $calls;

	/** @var array */
	private $refusals;

	/** @var array */
	private $signedIn;

	/** @var array */
	private $server;

	protected function _before()
	{
		$this->havePasskeyTable();
		e107::coreLan('usersettings');

		$this->restorePrefs = $this->withCorePrefs(array('passkeys' => null, 'siteurl' => e107::getPref('siteurl')));
		$this->server = $_SERVER;
		$this->signedIn = e107::getUser()->getData();
		e107::getUser()->setData(e107::user(USERID));
		$this->sharedUserExtended = e107::getUserExt();
		$noFields = clone $this->sharedUserExtended;
		$noFields->fieldDefinitions = array();
		$noFields->catDefinitions = array();
		e107::setRegistry(self::USER_EXTENDED, $noFields);
		$this->calls = array();
		$this->refusals = array();
		$this->sc = clone e107::getScBatch('usersettings');
		$this->sc->setVars(e107::user(USERID))->reset();
	}

	protected function _after()
	{
		e107::setRegistry(self::SERVICE, null);
		e107::setRegistry(self::USER_EXTENDED, $this->sharedUserExtended);
		e107::getUser()->setData($this->signedIn);
		call_user_func($this->restorePrefs);
		$_SERVER = $this->server;
		$this->dropPasskeyTable();
	}

	public function testWithTheSwitchOffEachSettingsTemplateRendersAsIfItHadNoPasskeysRow()
	{
		$this->switchTo(false, true);

		foreach(self::$packs as $pack)
		{
			$template = $this->editTemplateOf($pack);

			self::assertStringContainsString('{PASSWORD2}{PASSKEYS}', $template, $pack);
			self::assertStringContainsString("name='password2'", $this->rendered($template), $pack);
			self::assertSame($this->rendered(str_replace('{PASSKEYS}', '', $template)), $this->rendered($template), $pack);
		}

		self::assertSame(array(array('isSwitchedOn')), array_unique($this->calls, SORT_REGULAR));
	}

	public function testReadingEveryPackLeavesTheSettingsPagesOwnTemplateAndShortcodesAsTheyWere()
	{
		$shared = e107::getScBatch('usersettings');
		$legacyTemplate = $shared->legacyTemplate;
		$shared->legacyTemplate = array();

		try
		{
			foreach(self::$packs as $pack)
			{
				$this->editTemplateOf($pack);
			}

			self::assertSame(array(), $shared->legacyTemplate);
		}
		finally
		{
			$shared->legacyTemplate = $legacyTemplate;
		}

		self::assertNotEmpty(e107::getCoreTemplate('usersettings', '', true, true));
	}

	public function testATestLeavesTheCorePreferencesAsItFoundThem()
	{
		$found = e107::getConfig()->getPref();
		$this->switchTo(true, true);
		$this->atTheSite();
		$this->_after();
		$left = e107::getConfig()->getPref();
		$this->_before();

		self::assertSame(array_key_exists('passkeys', $found), array_key_exists('passkeys', $left), 'whether the core preferences hold a passkeys key');
		self::assertSame($found, $left);
	}

	public function testWithTheSwitchOnTheSameTemplateGainsTheRow()
	{
		$this->switchTo(true, true);
		$template = $this->editTemplateOf('');

		self::assertNotSame($this->rendered(str_replace('{PASSKEYS}', '', $template)), $this->rendered($template));
	}

	public function testWithTheSwitchOffTheShortcodeRunsNoQuery()
	{
		$this->plantPasskey(USERID, (int) e107::user(USERID)['user_join']);
		$this->atTheSite();

		foreach(array(0, '0', '', null, 'yes', ' 1', array(1)) as $switch)
		{
			e107::getConfig()->set('passkeys', $switch);
			$queries = e107::getDb()->queryCount();

			self::assertSame('', $this->sc->sc_passkeys(), var_export($switch, true));
			self::assertSame($queries, e107::getDb()->queryCount(), var_export($switch, true));
		}

		e107::getConfig()->set('passkeys', 1);

		self::assertStringStartsWith("<span class='passkey-count'>1</span> <a ", $this->sc->sc_passkeys());
	}

	public function testAMemberWithoutPasskeysIsOfferedThePage()
	{
		$this->switchTo(true, true);
		$row = $this->sc->sc_passkeys();

		self::assertSame("<span class='passkey-count'>".LAN_PASSKEY_NONE_YET."</span> <a class='btn btn-default btn-secondary btn-sm' href='".e_HTTP."index.php?passkeys'>".LAN_PASSKEY_MANAGE."</a>", $row);
	}

	public function testAtAnotherAddressAMemberSeesTheRowAsAtTheSiteUrl()
	{
		$this->switchTo(true, true, array(Passkeys::OBSTACLE_OTHER_ADDRESS));
		$row = $this->sc->sc_passkeys();

		self::assertSame("<span class='passkey-count'>".LAN_PASSKEY_NONE_YET."</span> <a class='btn btn-default btn-secondary btn-sm' href='".e_HTTP."index.php?passkeys'>".LAN_PASSKEY_MANAGE."</a>", $row);

		$this->addPasskey('Phone');

		self::assertStringStartsWith("<span class='passkey-count'>1</span> <a ", $this->sc->sc_passkeys());
	}

	public function testAMemberSeesHowManyPasskeysTheyHave()
	{
		$this->switchTo(true, true);
		$this->addPasskey('Phone');
		$this->addPasskey('Laptop');

		self::assertStringStartsWith("<span class='passkey-count'>2</span> <a ", $this->sc->sc_passkeys());
	}

	public function testUnavailableAtTheSiteUrlItShowsOnlyForAMemberWithPasskeys()
	{
		$cases = self::unavailableAtTheSiteUrl();

		foreach($cases as $case)
		{
			$this->switchTo(true, $case[0], $case[1]);

			self::assertSame('', $this->sc->sc_passkeys(), implode(' ', $case[1]));
		}

		$this->addPasskey('Phone');

		foreach($cases as $case)
		{
			$this->switchTo(true, $case[0], $case[1]);

			self::assertStringStartsWith("<span class='passkey-count'>1</span> <a ", $this->sc->sc_passkeys(), implode(' ', $case[1]));
		}
	}

	public function testNothingShowsOnAnotherMembersSettings()
	{
		$this->switchTo(true, true);
		$this->sc->setVars(array('user_id' => (string) (USERID + 1)));

		self::assertSame('', $this->sc->sc_passkeys());
		self::assertSame(array(), $this->calls);
	}

	public function testNothingShowsWhileAMainAdministratorIsLoggedInAsTheMember()
	{
		$this->switchTo(true, true);
		$parent = new ReflectionProperty('e_user', '_parent_id');
		$parent->setAccessible(true);
		$parent->setValue(e107::getUser(), 1);

		try
		{
			self::assertSame('', $this->sc->sc_passkeys());
		}
		finally
		{
			$parent->setValue(e107::getUser(), false);
		}

		self::assertSame(array(), $this->calls);
	}

	public function testTheShortcodeTakesNoParameters()
	{
		$this->switchTo(true, true);

		self::assertSame($this->sc->sc_passkeys(), e107::getParser()->parseTemplate('{PASSKEYS}', true, $this->sc));
		self::assertSame($this->sc->sc_passkeys(), $this->sc->sc_passkeys('anything'));
	}

	/**
	 * @param bool $switchedOn
	 * @param bool $available
	 * @param string[] $told the obstacles the service is told of
	 * @return void
	 */
	private function switchTo($switchedOn, $available, array $told = array())
	{
		e107::getConfig()->set('passkeys', (int) $switchedOn);
		$this->sc->__construct();
		$this->sc->setVars(e107::user(USERID))->reset();
		e107::setRegistry(self::SERVICE, new \Test\RecordingPasskeys($this->examplePasskeys($available, $switchedOn, $told), $this->calls, $this->refusals));
	}

	/**
	 * Leaves the service to e107::getPasskeys(), for a request at an https Site URL.
	 *
	 * @return void
	 */
	private function atTheSite()
	{
		e107::setRegistry(self::SERVICE, null);
		e107::getConfig()->set('siteurl', 'https://example.org/');
		$_SERVER['HTTP_HOST'] = 'example.org';
	}

	/**
	 * @param string $name
	 * @return void
	 */
	private function addPasskey($name)
	{
		$this->enrol($this->examplePasskeys(true), USERID, new SoftwareAuthenticator(-7), $name);
	}

	/**
	 * Hands the pack's other parts to the shortcodes as usersettings.php does, the core pack's where it has none.
	 *
	 * @param string $pack '', 'bootstrap4/' or 'legacy/'
	 * @return string the settings form's template in that pack
	 */
	private function editTemplateOf($pack)
	{
		$load = function ($pack)
		{
			$slot = __CLASS__.'/'.$pack;
			$template = e107::_getTemplate('usersettings', null, $slot, e_CORE.'templates/'.$pack.'usersettings_template.php', false, true);
			e107::setRegistry($slot, null);
			e107::setRegistry($slot.'/info', null);

			return $template;
		};

		$template = $load($pack) + $load('');

		$this->sc->legacyTemplate = array(
			'USER_EXTENDED_CAT'  => $template['extended-category'],
			'USEREXTENDED_FIELD' => $template['extended-field'],
			'REQUIRED_FIELD'     => varset($template['required-field'], ''),
		);

		return $template['edit'];
	}

	/**
	 * @param string $template
	 * @return string
	 */
	private function rendered($template)
	{
		$this->sc->reset();

		return e107::getParser()->parseTemplate($template, true, $this->sc);
	}
}

<?php

/**
 * What Admin > Emoticons stores when a pack's codes are saved, read back from the pages that print the stored codes.
 *
 * @see e107_admin/emoticon.php  emotec::saveConf()
 */
class EmoticonCodesFormTokenCest
{
	const PROBE_FILE = 'e107_tests_emoticon_codes_probe.php';

	const EMOTICONS = '/e107_admin/emoticon.php';

	/** Answers every visitor, a guest included, with the active pack's codes in it. */
	const EDITOR_SCRIPT = '/e107_plugins/tinymce4/wysiwyg.php?config=public';

	const CODE = ':probegrin:';

	const STORED_TOKEN = '0123456789abcdef0123456789abcdef';

	const STORED_NAME = 'probename';

	public function _before(AcceptanceTester $I)
	{
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());
		$I->probe('act=reset');
	}

	public function _after(AcceptanceTester $I)
	{
		$I->probe('act=reset');
	}

	public function savingAPacksCodesStoresTheCodesAndNothingElseOfTheForm(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
		$token = $I->grabFreshAdminToken(self::EMOTICONS);

		$I->sendPostRequest(self::EMOTICONS, array(
			'packID'    => 'default',
			'grin!png'  => self::CODE,
			'smile!png' => array(self::CODE),
			'sub_conf'  => 'no-value',
			'e-token'   => $token,
		));

		$I->assertSame(array('grin!png' => self::CODE), $I->grabProbeJson('act=dump'));

		$I->resetAllCookies();
		$I->amOnPage(self::EDITOR_SCRIPT);
		$I->seeInSource(self::CODE);
		$I->dontSeeInSource($token);
	}

	public function whatIsStoredAmongTheCodesIsNotPublished(AcceptanceTester $I)
	{
		$I->probe('act=plant');

		$I->amOnPage(self::EDITOR_SCRIPT);
		$I->seeInSource(self::CODE);
		$I->dontSeeInSource(self::STORED_TOKEN);
		$I->dontSeeInSource(self::STORED_NAME);

		$I->amOnProbe('act=panel');
		$I->seeInSource(self::CODE);
		$I->dontSeeInSource(self::STORED_TOKEN);
		$I->dontSeeInSource(self::STORED_NAME);
	}

	/**
	 * @return string
	 */
	private function probeSource()
	{
		$code = self::CODE;
		$token = self::STORED_TOKEN;
		$name = self::STORED_NAME;

		return <<<PHP
<?php
// Fixture for EmoticonCodesFormTokenCest.
\$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');

\$sql = e107::getDb();
\$act = isset(\$_GET['act']) ? \$_GET['act'] : '';

switch(\$act)
{
	case 'reset':
	case 'plant':
		\$codes = array('grin!png' => ':D');

		if(\$act === 'plant')
		{
			\$codes = array(
				'e-token'                   => '{$token}',
				'smile!png'                 => array(':)'),
				'x\\x22 {$name}=\\x22!png' => ':P',
				'grin!png'                  => '{$code}',
			);
		}

		\$sql->delete('core', "e107_name = 'emote_default'");
		\$sql->insert('core', array('e107_name' => 'emote_default', 'e107_value' => e107::serialize(\$codes)));
		e107::getConfig('emote')->clearPrefCache('emote');
		echo "PROBE_OK\n";
		break;

	case 'dump':
		echo "PROBE_OK\n".json_encode(e107::unserialize(\$sql->retrieve('core', 'e107_value', "e107_name = 'emote_default'")))."\n";
		break;

	case 'panel':
		echo r_emote();
		break;

	default:
		echo "PROBE_UNKNOWN_ACTION\n";
}
PHP;
	}
}

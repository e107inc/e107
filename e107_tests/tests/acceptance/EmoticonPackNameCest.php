<?php

/**
 * Which pack names Admin > Emoticons accepts, and that a stored one is printed only when the site has that pack.
 *
 * @see e107_admin/emoticon.php
 * @see e_emote::getList()
 */
class EmoticonPackNameCest
{
	const PROBE_FILE = 'e107_tests_emoticon_pack_probe.php';

	const EMOTICONS = '/e107_admin/emoticon.php';

	const NAME = "x'/title='probepack";

	/** Answers every visitor with the smileys the editor offers. */
	const EDITOR_SCRIPT = '/e107_plugins/tinymce4/wysiwyg.php?config=public';

	/** The name under which the codes of a pack called NAME are looked up. */
	const ROW = 'xtitleprobepack';

	public function _before(AcceptanceTester $I)
	{
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());
		$I->probe('act=reset');
	}

	public function _after(AcceptanceTester $I)
	{
		$I->probe('act=reset');
	}

	public function onlyAPackTheSiteHasCanBeMadeTheDefault(AcceptanceTester $I)
	{
		$I->loginAsDelegatedAdmin('p7emopack', 'F');

		$this->chooseDefault($I, self::NAME);
		$I->assertSame('default', $this->storedDefault($I));

		$I->probe('act=other');
		$this->chooseDefault($I, 'default');
		$I->assertSame('default', $this->storedDefault($I));
	}

	public function theNameOfAPackTheSiteLacksIsNotPrinted(AcceptanceTester $I)
	{
		$I->probe('act=plant');

		foreach(array($I->grabProbe('act=panel'), $this->editorScript($I)) as $page)
		{
			$I->assertStringNotContainsString('probepack', $page);
			$I->assertStringNotContainsString('grin.png', $page);
		}
	}

	public function theSmileysOfTheDefaultPackArePrinted(AcceptanceTester $I)
	{
		foreach(array($I->grabProbe('act=panel'), $this->editorScript($I)) as $page)
		{
			$I->assertStringContainsString('emotes/default/grin.png', $page);
		}
	}

	/**
	 * @param AcceptanceTester $I
	 * @return string
	 */
	private function editorScript(AcceptanceTester $I)
	{
		$I->amOnPage(self::EDITOR_SCRIPT);

		return $I->grabPageSource();
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $pack
	 * @return void
	 */
	private function chooseDefault(AcceptanceTester $I, $pack)
	{
		$I->sendPostRequest(self::EMOTICONS, array(
			'defPack_'.$pack => '1',
			'e-token'        => $I->grabFreshAdminToken(self::EMOTICONS),
		));
	}

	/**
	 * @param AcceptanceTester $I
	 * @return string
	 */
	private function storedDefault(AcceptanceTester $I)
	{
		$stored = $I->grabProbeJson('act=dump');

		return $stored['pack'];
	}

	/**
	 * @return string
	 */
	private function probeSource()
	{
		$name = addslashes(self::NAME);
		$row = self::ROW;

		return <<<PHP
<?php
// Fixture for EmoticonPackNameCest.
\$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');

\$sql = e107::getDb();
\$act = isset(\$_GET['act']) ? \$_GET['act'] : '';

switch(\$act)
{
	case 'reset':
	case 'other':
	case 'plant':
		\$packs = array('reset' => 'default', 'other' => 'probeother', 'plant' => '{$name}');
		\$sql->delete('core', "e107_name = 'emote_{$row}'");

		if(\$act === 'plant')
		{
			\$sql->insert('core', array('e107_name' => 'emote_{$row}', 'e107_value' => e107::serialize(array('grin!png' => ':D'))));
		}

		e107::getConfig()->set('emotepack', \$packs[\$act])->save(false, true, false);
		e107::getConfig('emote')->clearPrefCache('emote');
		echo "PROBE_OK\n";
		break;

	case 'dump':
		\$prefs = e107::unserialize(\$sql->retrieve('core', 'e107_value', "e107_name = 'SitePrefs'"));
		echo "PROBE_OK\n".json_encode(array('pack' => \$prefs['emotepack']))."\n";
		break;

	case 'panel':
		echo "PROBE_OK\n".r_emote();
		break;

	default:
		echo "PROBE_UNKNOWN_ACTION\n";
}
PHP;
	}
}

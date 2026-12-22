<?php

/**
 * A search area's label and an emoticon's codes fill their fields in the admin area whole, whatever quotes they hold.
 *
 * @see e107_admin/search.php
 * @see e107_admin/emoticon.php
 */
class AdminSettingWithAnApostropheCest
{
	const PROBE_FILE = 'e107_tests_apostrophe_setting_probe.php';

	/** As the admin forms store the texts below. */
	const STORED = array(
		'plain' => 'It&#039;s &quot;here&quot; &amp; there',
		'html'  => '[html]It&#039;s here, isn&#039;t it',
		'tag'   => 'Use &lt;b&gt; here',
	);

	const TYPED = array(
		'plain' => 'It\'s "here" & there',
		'html'  => "[html]It's here, isn't it",
	);

	public function _before(AcceptanceTester $I)
	{
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());
	}

	public function _after(AcceptanceTester $I)
	{
		$I->probe('act=reset');
	}

	public function aSearchAreasLabelFillsItsField(AcceptanceTester $I)
	{
		$I->loginAsAdmin();

		foreach(self::TYPED as $which => $typed)
		{
			$I->probe('act=set&which='.$which);
			$I->amOnPage('/e107_admin/search.php?edit.c.news');
			$I->seeInField('input[name=pre_title_alt]', $typed);
		}
	}

	public function aSearchAreasLabelThatNamesATagIsSavedAsText(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
		$I->probe('act=set&which=tag');
		$I->amOnPage('/e107_admin/search.php?edit.c.news');
		$I->seeInField('input[name=pre_title_alt]', 'Use &lt;b> here');
		$I->click('update_handler');

		$I->assertStringContainsString('LABEL '.self::STORED['tag']."\n", $I->probe('act=label'));
	}

	public function anEmoticonsCodesFillTheirField(AcceptanceTester $I)
	{
		$I->loginAsAdmin();

		foreach(self::TYPED as $which => $typed)
		{
			$I->probe('act=set&which='.$which);
			$I->amOnPage('/e107_admin/emoticon.php');
			$I->click('button[name=subPack_default]');
			$I->seeInField('input[name="grin!png"]', $typed);
		}
	}

	public function anEmoticonsCodeThatNamesATagIsSavedAsText(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
		$I->probe('act=set&which=tag');
		$I->amOnPage('/e107_admin/emoticon.php');
		$I->click('button[name=subPack_default]');
		$I->seeInField('input[name="grin!png"]', 'Use &lt;b> here');
		$I->click('button[name=sub_conf]');

		$I->assertStringContainsString('CODES '.self::STORED['tag']."\n", $I->probe('act=codes'));
	}

	/**
	 * @return string
	 */
	private function probeSource()
	{
		$stored = var_export(self::STORED, true);

		return <<<PHP
<?php
// Fixture for AdminSettingWithAnApostropheCest.
\$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');

if(isset(\$_GET['act']) && \$_GET['act'] === 'label')
{
	exit('LABEL '.e107::getConfig('search')->getPref('core_handlers/news/pre_title_alt')."\nPROBE_OK\n");
}

\$sql = e107::getDb();

if(isset(\$_GET['act']) && \$_GET['act'] === 'codes')
{
	\$saved = e107::unserialize(\$sql->retrieve('core', 'e107_value', "e107_name = 'emote_default'"));
	exit('CODES '.\$saved['grin!png']."\nPROBE_OK\n");
}

\$stored = {$stored};
\$which = isset(\$_GET['which']) ? \$_GET['which'] : '';
\$label = isset(\$stored[\$which]) ? \$stored[\$which] : '';
\$codes = isset(\$stored[\$which]) ? \$stored[\$which] : ':D';

e107::getConfig('search')->setPref('core_handlers/news/pre_title_alt', \$label)->save(false, true, false);
\$sql->delete('core', "e107_name = 'emote_default'");
\$sql->insert('core', array('e107_name' => 'emote_default', 'e107_value' => e107::serialize(array('grin!png' => \$codes))));
e107::getConfig('emote')->clearPrefCache('emote');
echo "PROBE_OK\n";
PHP;
	}
}

<?php

/**
 * On a multi-language site, whether the languages an administrator holds are asked about before a request changes anything.
 *
 * @see e_user_model::checkLanguageAdminPerms()
 * @see e107_admin/language_permission.php
 */
class LanguagePermissionOrderCest
{
	const PROBE_FILE = 'e107_tests_language_permission_probe.php';

	const CREATE = '/e107_admin/newspost.php?mode=main&action=create';

	const TITLE = 'p7 stored in Spanish';

	public function _before(AcceptanceTester $I)
	{
		$I->writeAppFile('e107_languages/Spanish/Spanish.php', file_get_contents(APP_PATH.'/e107_languages/English/English.php'));
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());
		$I->probe('act=create');
		$I->haveSitePrefUntilAfter('multilanguage', 1);
	}

	public function _after(AcceptanceTester $I)
	{
		$I->resetAllCookies();
		$I->probe('act=drop');
		$I->restoreSitePrefs();
	}

	public function anAdministratorOfOneLanguageCannotSaveInAnother(AcceptanceTester $I)
	{
		$I->loginAsDelegatedAdmin('p7lanenglish', 'H.English.');

		$this->createANewsItem($I, 'English', 'Spanish');

		$I->seeInCurrentUrl('elan=English');
		$I->assertSame(array('rows' => 0), $I->grabProbeJson('act=count'));
	}

	public function anAdministratorOfTheLanguageSavesInIt(AcceptanceTester $I)
	{
		$I->loginAsDelegatedAdmin('p7lanspanish', 'H.Spanish.');

		$this->createANewsItem($I, 'Spanish', 'Spanish');

		$I->assertSame(array('rows' => 1), $I->grabProbeJson('act=count'));
	}

	public function theFrontEndEditorAsksToo(AcceptanceTester $I)
	{
		foreach(array('p7lanenglish' => 'English', 'p7lanspanish' => 'Spanish') as $name => $language)
		{
			$I->resetAllCookies();
			$I->loginAsDelegatedAdmin($name, 'H1.'.$language.'.');
			$token = $I->grabFreshAdminToken('/e107_admin/newspost.php');
			$I->probe('act=editable&elan=Spanish');

			$I->sendAjaxPostRequest('/e107_web/js/inline.php', array(
				'sc'        => 'title',
				'id'        => $I->grabProbeJson('act=item')['id'],
				'token'     => 'p7editable',
				'content'   => $name,
				'ajax_used' => '1',
				'e-token'   => $token,
			));

			$stored = $I->grabProbeJson('act=item');
			$I->assertSame($language === 'Spanish' ? $name : self::TITLE, $stored['title']);
		}
	}

	public function theMenuManagerAsksBeforeItAnswers(AcceptanceTester $I)
	{
		$I->loginAsDelegatedAdmin('p7lanenglish', '2.English.');

		$I->amOnPage('/e107_admin/menus.php?elan=Spanish&ajax_used=1');

		$I->seeInCurrentUrl('elan=English');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $formLanguage the language the form is opened in
	 * @param string $saveLanguage the language the form is sent to
	 * @return void
	 */
	private function createANewsItem(AcceptanceTester $I, $formLanguage, $saveLanguage)
	{
		$token = $I->grabFreshAdminToken(self::CREATE.'&elan='.$formLanguage);

		$I->sendPostRequest(self::CREATE.'&elan='.$saveLanguage, array(
			'news_title'            => 'p7 in another language',
			'news_sef'              => 'p7-in-another-language',
			'news_body'             => array('p7 in another language'),
			'news_summary'          => '',
			'news_thumbnail'        => '',
			'news_meta_title'       => '',
			'news_meta_keywords'    => '',
			'news_meta_description' => '',
			'news_class'            => '0',
			'news_render_type'      => '0',
			'news_template'         => 'default',
			'news_datestamp'        => '',
			'news_start'            => '',
			'news_end'              => '',
			'news_sticky'           => '0',
			'news_allow_comments'   => '0',
			'news_meta_robots'      => '',
			'news_category'         => '1',
			'etrigger_submit'       => 'create',
			'e-token'               => $token,
		));
	}

	/**
	 * @return string
	 */
	private function probeSource()
	{
		$title = self::TITLE;

		return <<<PHP
<?php
// Fixture for LanguagePermissionOrderCest.
\$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');

\$sql = e107::getDb();
\$table = MPREFIX.'lan_spanish_news';

switch(isset(\$_GET['act']) ? \$_GET['act'] : '')
{
	case 'create':
		\$sql->gen('DROP TABLE IF EXISTS `'.\$table.'`');
		\$sql->gen('CREATE TABLE `'.\$table.'` LIKE `'.MPREFIX.'news`');
		echo "PROBE_OK\\n";
		break;

	case 'drop':
		\$sql->gen('DROP TABLE IF EXISTS `'.\$table.'`');
		echo "PROBE_OK\\n";
		break;

	case 'editable':
		\$sql->gen("INSERT INTO `".\$table."` (news_title, news_sef, news_body, news_extended, news_meta_description, news_summary, news_thumbnail) VALUES ('{$title}', '', '', '', '', '', '')");
		\$_SESSION[e_parse_shortcode::EDITABLE_SESSION_KEY]['p7editable'] = array(
			'perms'      => 'H1',
			'where'      => array(),
			'table'      => 'news',
			'pid'        => 'news_id',
			'shortcodes' => array('title' => array('field' => 'news_title', 'type' => 'text')),
		);
		echo "PROBE_OK\\n";
		break;

	case 'item':
		\$sql->gen('SELECT news_id AS id, news_title AS title FROM `'.\$table.'` ORDER BY news_id DESC LIMIT 1');
		echo "PROBE_OK\\n".json_encode(\$sql->fetch())."\\n";
		break;

	case 'count':
		\$sql->gen('SELECT COUNT(*) AS rows_found FROM `'.\$table.'`');
		\$row = \$sql->fetch();
		echo "PROBE_OK\\n".json_encode(array('rows' => (int) \$row['rows_found']))."\\n";
		break;

	default:
		echo "PROBE_UNKNOWN_ACTION\\n";
}
PHP;
	}
}

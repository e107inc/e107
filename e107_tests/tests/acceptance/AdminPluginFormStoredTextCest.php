<?php

/**
 * A text another administrator stored with its markup encoded stays text when a plugin's admin form that holds it is saved.
 */
class AdminPluginFormStoredTextCest
{
	/** As toDB() stores a text with a tag typed by somebody who may not post HTML. */
	const STORED = 'Use &lt;b id=k4w9t&gt; here';

	/** As a plain box holds STORED for somebody whose text is saved as HTML. */
	const BOX = 'Use &lt;b id=k4w9t> here';

	/** @var string|null the plugin a test installed */
	private $plugin;

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();

		if($this->plugin !== null)
		{
			$I->dropPluginInstall($this->plugin);
			$this->plugin = null;
		}

		$I->dropPluginProbe();
	}

	public function aPollKeepsItsTitle(AcceptanceTester $I)
	{
		$this->haveForms($I, 'poll');
		$poll = $I->haveInDatabase('e107_polls', array(
			'poll_datestamp' => time(), 'poll_admin_id' => 1, 'poll_title' => self::STORED, 'poll_options' => 'One'.chr(1).'Two'.chr(1),
			'poll_votes' => '', 'poll_ip' => '', 'poll_type' => 1,
		));

		$I->amOnPage('/e107_plugins/poll/admin_config.php');
		$I->click('button[name="edit['.$poll.']"], input[name="edit['.$poll.']"]');
		$I->seeInField('poll_title', self::BOX);
		$I->click('submit');

		$I->seeInDatabase('e107_polls', array('poll_id' => $poll, 'poll_title' => self::STORED, 'poll_options' => 'One'.chr(1).'Two'.chr(1)));
	}

	public function theForumRulesKeepTheirText(AcceptanceTester $I)
	{
		$this->haveForms($I, 'forum');
		$types = array('guest' => 'forum_rules_guest', 'member' => 'forum_rules_member', 'admin' => 'forum_rules_admin');

		foreach($types as $who => $type)
		{
			$I->haveInDatabase('e107_generic', array('gen_type' => $type, 'gen_datestamp' => time(), 'gen_user_id' => 0, 'gen_ip' => '', 'gen_intdata' => 0, 'gen_chardata' => $who.' '.self::STORED));
		}

		$I->amOnPage('/e107_plugins/forum/forum_admin.php?mode=main&action=rules');

		foreach($types as $who => $type)
		{
			$I->seeInField($who.'rules', $who.' '.self::BOX);
			$I->checkOption($who.'_active');
		}

		$I->click('frsubmit');

		foreach($types as $who => $type)
		{
			$I->seeInDatabase('e107_generic', array('gen_type' => $type, 'gen_intdata' => 1, 'gen_chardata' => $who.' '.self::STORED));
		}
	}

	public function theDownloadSettingsKeepTheirTexts(AcceptanceTester $I)
	{
		$this->haveForms($I, 'download');
		$I->haveSitePrefUntilAfter('agree_text', 'Agree '.self::STORED);
		$I->haveSitePrefUntilAfter('download_denied', 'Denied '.self::STORED);

		$I->amOnPage('/e107_plugins/download/admin_download.php?mode=main&action=settings');
		$I->seeInField('agree_text', 'Agree '.self::BOX);
		$I->seeInField('download_denied', 'Denied '.self::BOX);
		$I->click('updatedownlaodoptions');

		$I->assertSame('Agree '.self::STORED, $I->haveSitePref('agree_text'));
		$I->assertSame('Denied '.self::STORED, $I->haveSitePref('download_denied'));
	}

	public function aNewsletterAndItsIssueKeepTheirTexts(AcceptanceTester $I)
	{
		$this->haveForms($I, 'newsletter');
		$letter = array('newsletter_title' => 'Letter', 'newsletter_text' => 'Text '.self::STORED, 'newsletter_header' => 'Header '.self::STORED, 'newsletter_footer' => 'Footer '.self::STORED);
		$issue = array('newsletter_title' => 'Issue', 'newsletter_text' => 'Issue '.self::STORED);
		$rest = array('newsletter_datestamp' => time(), 'newsletter_header' => '', 'newsletter_footer' => '', 'newsletter_subscribers' => '', 'newsletter_flag' => 0, 'newsletter_issue' => '');
		$letterId = $I->haveInDatabase('e107_newsletter', $letter + $rest + array('newsletter_parent' => 0));
		$issueId = $I->haveInDatabase('e107_newsletter', $issue + $rest + array('newsletter_parent' => $letterId));

		$I->amOnPage('/e107_plugins/newsletter/admin_config.php?edit.'.$letterId);
		$I->seeInField('newsletter_header', 'Header '.self::BOX);
		$I->click('createNewsletter');
		$I->seeInDatabase('e107_newsletter', array('newsletter_id' => $letterId) + $letter);

		$I->amOnPage('/e107_plugins/newsletter/admin_config.php?edit.'.$issueId);
		$I->seeInField('newsletter_text', 'Issue '.self::BOX);
		$I->click('createIssue');
		$I->seeInDatabase('e107_newsletter', array('newsletter_id' => $issueId) + $issue);
	}

	public function aSiteMapImportKeepsTheNameOfWhatItLists(AcceptanceTester $I)
	{
		$this->haveForms($I, 'gsitemap');
		$news = $this->haveNews($I, self::STORED);
		$address = $this->openImportOf($I, $news);
		$I->click('import_links');

		$I->seeInDatabase('e107_gsitemap', array('gsitemap_table' => 'news', 'gsitemap_table_id' => $news, 'gsitemap_name' => self::STORED, 'gsitemap_plugin' => 'news', 'gsitemap_url like' => '%'.$address));
	}

	public function aSiteMapImportTakesANameWithAnySignInIt(AcceptanceTester $I)
	{
		$this->haveForms($I, 'gsitemap');
		$news = $this->haveNews($I, 'k4w9t [code]&lt;b id=k4w9t&gt;x^[/code] ^^ R&amp;D &quot;5&quot; 100%');
		$address = $this->openImportOf($I, $news);
		$I->click('import_links');

		$I->seeInDatabase('e107_gsitemap', array('gsitemap_table' => 'news', 'gsitemap_table_id' => $news, 'gsitemap_plugin' => 'news', 'gsitemap_url like' => '%'.$address));
		$name = $I->grabFromDatabase('e107_gsitemap', 'gsitemap_name', array('gsitemap_table_id' => $news, 'gsitemap_table' => 'news'));
		$I->assertStringStartsWith('k4w9t [code]', $name);
		$I->assertStringEndsWith('x^[/code] ^^ R&amp;D &quot;5&quot; 100%', $name);
		$I->assertStringNotContainsString('<', $name);
	}

	public function aSiteMapImportTakesOnlyWhatItLists(AcceptanceTester $I)
	{
		$this->haveForms($I, 'gsitemap');
		$news = $this->haveNews($I, 'News k4w9t');
		$this->openImportOf($I, $news);
		$I->submitForm('#form', array('importid' => array('News k4w9t^https://example.com/^News^news^news^'.$news)), 'import_links');

		$I->dontSeeInDatabase('e107_gsitemap', array('gsitemap_name' => 'News k4w9t'));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string           $title as stored
	 * @return int its id
	 */
	private function haveNews(AcceptanceTester $I, $title)
	{
		return $I->haveInDatabase('e107_news', \Test\Rows::news(array(
			'news_title' => $title, 'news_sef' => 'k4w9t', 'news_datestamp' => time() - 3600, 'news_author' => 1, 'news_category' => 1,
		)));
	}

	/**
	 * @param AcceptanceTester $I left on the site map's import page, the news item ticked
	 * @param int              $news
	 * @return string the end of the address the page shows for it
	 */
	private function openImportOf(AcceptanceTester $I, $news)
	{
		$I->amOnPage('/e107_plugins/gsitemap/admin_config.php?mode=main&action=import');
		$row = "//tr[td[3]//label[contains(., 'k4w9t')]]";
		$I->checkOption($row."//input[@name='importid[]']");

		return $I->grabTextFrom($row.'/td[4]');
	}

	public function aFeedImportKeepsTheNameOfWhatItListsInItsDescriptionToo(AcceptanceTester $I)
	{
		$this->haveForms($I, 'rss_menu');
		$category = $I->haveInDatabase('e107_news_category', array('category_name' => self::STORED, 'category_sef' => 'k4w9t', 'category_icon' => '', 'category_meta_description' => '', 'category_meta_keywords' => ''));

		$I->amOnPage('/e107_plugins/rss_menu/admin_prefs.php?mode=main&action=import');
		$box = $I->grabAttributeFrom('input[name^="topic_id["][value="'.$category.'"]', 'name');
		$I->checkOption(str_replace('topic_id', 'importid', $box));
		$I->click('import_rss');

		foreach(array('rss_name', 'rss_text') as $column)
		{
			$I->assertStringContainsString(self::STORED, $I->grabFromDatabase('e107_rss', $column, array('rss_topicid' => $category)));
		}
	}

	/**
	 * @param AcceptanceTester $I left signed in as the main administrator, with plain boxes
	 * @param string           $plugin installed until the test ends
	 */
	private function haveForms(AcceptanceTester $I, $plugin)
	{
		$I->havePluginInstalled($plugin);
		$this->plugin = $plugin;
		$I->haveSitePrefUntilAfter('wysiwyg', '0');
		$I->loginAsAdmin();
	}
}

<?php

/**
 * List New Items prints a download's author and category once, as their author saved them, and its name as text, however the name is cut.
 */
class ListNewDownloadsCest
{
	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('download');
		$I->havePluginInstalled('list_new');

		$category = $I->haveInDatabase('e107_download_category', array(
			'download_category_name' => 'Lc '.$this->storedQuoteInQuote('i', 'c'), 'download_category_description' => 'fixture',
			'download_category_icon' => '', 'download_category_parent' => 0, 'download_category_class' => 0,
			'download_category_order' => 1, 'download_category_sef' => 'lnd-category-'.uniqid(),
		));
		$this->haveDownload($I, $category, 'Lnd plain &amp; simple', 'La '.$this->storedQuoteInQuote('b', 'a'), 4000);
		$this->haveDownload($I, $category, 'Lnd name <s title=&quot;x autofocus onfocus=lnd_name() y&quot;>name</s>', 'Lnd author', 3000);
		$this->haveDownload($I, $category, '&quot;onclick=lnd_cut()//', 'Lnd author', 2000);
		$this->haveDownload($I, $category, '<u title=&quot;aaaaaaaaaaaaaaaaaaaa&quot;>x</u>', 'Lnd author', 1000);

		$I->amOnPage('/e107_plugins/list_new/list.php');
		$I->havePluginPrefUntilAfter('list_new', 'download_recent_page_display', '1');
		$I->havePluginPrefUntilAfter('list_new', 'download_recent_page_amount', '10');
		$I->havePluginPrefUntilAfter('list_new', 'download_recent_page_author', '1');
		$I->havePluginPrefUntilAfter('list_new', 'download_recent_page_category', '1');
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	public function eachValueIsPrintedOnce(AcceptanceTester $I)
	{
		$I->amOnPage('/e107_plugins/list_new/list.php');

		$I->see('Lnd plain & simple');
		$I->see('Lnd name name');
		$I->seeElement('b[title^=\'"tabindex=1 autofocus onfocus=lnd_a()\']');
		$I->seeElement('i[title^=\'"tabindex=1 autofocus onfocus=lnd_c()\']');
		$I->dontSeeElement('[onfocus^="lnd_"]');
	}

	public function aCutNameLeavesNoAttributeOpen(AcceptanceTester $I)
	{
		$I->havePluginPrefUntilAfter('list_new', 'download_recent_page_author', '0');
		$I->havePluginPrefUntilAfter('list_new', 'download_recent_page_category', '0');
		$I->havePluginPrefUntilAfter('list_new', 'recent_page_char_heading', '20');
		$I->havePluginPrefUntilAfter('list_new', 'recent_page_char_postfix', '...');

		$I->amOnPage('/e107_plugins/list_new/list.php');

		$I->see('Lnd plain & simp...');
		$I->dontSeeElement('[onclick^="lnd_"]');
		$I->dontSeeElement('[onfocus^="lnd_"]');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int $category
	 * @param string $name as toDB() stores it
	 * @param string $author as toDB() stores it
	 * @param int $age seconds before now
	 * @return void
	 */
	private function haveDownload(AcceptanceTester $I, $category, $name, $author, $age)
	{
		$I->haveInDatabase('e107_download', array(
			'download_name' => $name, 'download_url' => '', 'download_sef' => 'lnd-download-'.uniqid(), 'download_author' => $author,
			'download_author_email' => '', 'download_author_website' => '', 'download_description' => 'fixture',
			'download_keywords' => '', 'download_filesize' => 12, 'download_requested' => 0, 'download_category' => $category,
			'download_active' => 1, 'download_datestamp' => time() - $age, 'download_thumb' => '', 'download_image' => '',
			'download_comment' => 0, 'download_class' => 0, 'download_mirror' => '', 'download_mirror_type' => 0, 'download_visible' => 0,
		));
	}

	/**
	 * @param string $tag
	 * @param string $id
	 * @return string an element whose title holds both kinds of quote, as toDB() stores it for an author who may post HTML
	 */
	private function storedQuoteInQuote($tag, $id)
	{
		return '<'.$tag.' title=&quot;&amp;quot;tabindex=1 autofocus onfocus=lnd_'.$id.'() x=&amp;quot;&#039;&quot;>t</'.$tag.'>';
	}
}

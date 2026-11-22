<?php

/**
 * The newsletter archive prints a released issue's number as text.
 */
class NewsletterArchiveIssueNumberCest
{
	public function _after(AcceptanceTester $I)
	{
		$I->dropPluginInstall('newsletter');
		$I->dropPluginProbe();
	}

	public function anIssueNumberIsPrintedAsText(AcceptanceTester $I)
	{
		$I->havePluginInstalled('newsletter');
		$parent = $I->haveInDatabase('e107_newsletter', $this->row('Letter q7a', 0, ''));
		$I->haveInDatabase('e107_newsletter', $this->row('Issue q7a', $parent, '<b title=&quot;x autofocus onfocus=numq7a() y&quot;>3</b>'));
		$I->haveInDatabase('e107_newsletter', $this->row('Plain issue q7a', $parent, '12'));

		$I->loginAsAdmin();
		$I->amOnPage('/e107_plugins/newsletter/nl_archive.php?show.'.$parent);
		$I->see('Issue q7a');
		$I->dontSeeElement('b[onfocus]');
		$I->see('<b title="x autofocus onfocus=numq7a() y">3</b>');
		$I->seeInSource("\t12\n");
	}

	/**
	 * @param string $title
	 * @param int $parent 0 for a newsletter, its newsletter's id for an issue
	 * @param string $issue as {@see e_parse::toDB()} stores it
	 * @return array<string, int|string> an e107_newsletter row, released when it is an issue
	 */
	private function row($title, $parent, $issue)
	{
		return array(
			'newsletter_datestamp' => time(), 'newsletter_title' => $title, 'newsletter_text' => 'q7a', 'newsletter_header' => '',
			'newsletter_footer' => '', 'newsletter_subscribers' => '', 'newsletter_parent' => $parent, 'newsletter_flag' => $parent ? 1 : 0,
			'newsletter_issue' => $issue,
		);
	}
}

<?php

/**
 * The newsletter admin page prints a stored title, an issue number and a subscriber's email address as text.
 */
class NewsletterAdminListStoredTitleCest
{
	public function _after(AcceptanceTester $I)
	{
		$I->dropPluginInstall('newsletter');
		$I->dropPluginProbe();
	}

	public function aStoredTitleAndAnIssueNumberArePrintedAsText(AcceptanceTester $I)
	{
		$I->havePluginInstalled('newsletter');
		$plain = $I->haveInDatabase('e107_newsletter', $this->row('Plain q7l', 0, '7'));
		$parent = $I->haveInDatabase('e107_newsletter', $this->row('Letterq7l <span title=&quot;x autofocus onfocus=letterq7l() y&quot;>S</span>', 0, ''));
		$I->haveInDatabase('e107_newsletter', $this->row('Issueq7l <i title=&quot;x autofocus onfocus=issueq7l() y&quot;>I</i>', $parent, '<b title=&quot;x autofocus onfocus=numq7l() y&quot;>3</b>'));
		$I->haveInDatabase('e107_newsletter', $this->row('Plain issue q7l', $plain, '12'));

		$I->loginAsAdmin();
		$I->amOnPage('/e107_plugins/newsletter/admin_config.php');
		$I->see('Letterq7l');
		$I->see('Issueq7l');
		$I->dontSeeElement('span[onfocus]');
		$I->dontSeeElement('i[onfocus]');
		$I->dontSeeElement('b[onfocus]');
		$I->see('Letterq7l <span title="x autofocus onfocus=letterq7l() y">S</span>');
		$I->see('Issueq7l <i title="x autofocus onfocus=issueq7l() y">I</i>');
		$I->see('<b title="x autofocus onfocus=numq7l() y">3</b>');
		$I->seeInSource('<td>Plain q7l</td>');
		$I->seeInSource('<td>12</td>');
		$I->seeInSource('<td>[ '.$plain.' ] Plain issue q7l</td>');
	}

	public function aSubscribersEmailAddressIsPrintedAsText(AcceptanceTester $I)
	{
		$I->havePluginInstalled('newsletter');
		$member = $I->haveMember('q7lsubscriber', 'CorrectHorse1', array('user_email' => 'Emailq7l <b title="q7l">E</b>'));
		$letter = $I->haveInDatabase('e107_newsletter', array('newsletter_subscribers' => (string) $member) + $this->row('Letter q7l', 0, ''));

		$I->loginAsAdmin();
		$I->amOnPage('/e107_plugins/newsletter/admin_config.php?vs.'.$letter);

		$I->see('Emailq7l <b title="q7l">E</b>');
		$I->dontSeeElement('b[title=q7l]');
	}

	/**
	 * @param string $title as {@see e_parse::toDB()} stores it
	 * @param int $parent 0 for a newsletter, its newsletter's id for an issue
	 * @param string $issue
	 * @return array<string, int|string> an e107_newsletter row
	 */
	private function row($title, $parent, $issue)
	{
		return array(
			'newsletter_datestamp' => time(), 'newsletter_title' => $title, 'newsletter_text' => 'q7l', 'newsletter_header' => '',
			'newsletter_footer' => '', 'newsletter_subscribers' => '', 'newsletter_parent' => $parent, 'newsletter_flag' => 0,
			'newsletter_issue' => $issue,
		);
	}
}

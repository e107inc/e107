<?php

/**
 * Admin » Users names each status in its menus with the word alone, and shows what a member typed as text.
 */
class UsersStatusLabelCest
{
	const LIST_PAGE = '/e107_admin/users.php?mode=main&action=list';

	const EDIT_PAGE = '/e107_admin/users.php?mode=main&action=edit&id=';

	/** @var string[] user_ban => its name */
	private $statuses = array('Active', 'Banned', 'Not Verified', 'Bounced', 'Deleted');

	public function theListsFilterAndBatchMenusNameEachStatus(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
		$I->amOnPage(self::LIST_PAGE);

		foreach($this->statuses as $status => $name)
		{
			$I->assertSame(array($name, $name), array_map('trim', $I->grabMultiple('option[value="user_ban__'.$status.'"]')),
				'The filter and the batch menu each name status '.$status.'.');
		}

		$this->dontSeeALabelInAMenu($I);
	}

	public function theEditFormNamesEachStatus(AcceptanceTester $I)
	{
		$member = $I->haveMember('statuslabelmember', 'statuslabelPass');

		$I->loginAsAdmin();
		$I->amOnPage(self::EDIT_PAGE.$member);

		$I->assertSame($this->statuses, array_map('trim', $I->grabMultiple('select[name="user_ban"] option')));
		$this->dontSeeALabelInAMenu($I);
	}

	public function theMainAdministratorsEditFormShowsTheStatusAsALabel(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
		$I->amOnPage(self::EDIT_PAGE.'1');

		$I->see('Active', 'span.label-status');
		$I->dontSeeElement('select[name="user_ban"]');
	}

	public function theListShowsTheStatusAsALabelAndTagsInARealNameAsText(AcceptanceTester $I)
	{
		$I->haveMember('statuslabelmember', 'statuslabelPass', array('user_ban' => 1, 'user_login' => 'Real <i id=statuslabeltag>name</i>'));

		$I->loginAsAdmin();
		$I->amOnPage(self::LIST_PAGE.'&searchquery=statuslabelmember');

		$I->see('Banned', 'td span.label-status');
		$I->see('Real <i id=statuslabeltag>name</i>');
		$I->dontSeeElement('#statuslabeltag');
	}

	/**
	 * @param AcceptanceTester $I on a page read from its source, as a browser leaves tags in an <option> out
	 */
	private function dontSeeALabelInAMenu(AcceptanceTester $I)
	{
		$I->assertSame(0, preg_match('/<option[^>]*>[^<]*<span/', $I->grabPageSource()), 'No menu holds the HTML of a label.');
	}
}

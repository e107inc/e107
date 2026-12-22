<?php

/**
 * The media addresses of a news submission reach the form that approves it as text, whatever the submitter typed.
 */
class SubmittedNewsMediaCest
{
	const TITLE = 'e107 tests submitted media';

	const MEMBER = 'subnewsmedia';

	const MEMBER_PASS = 'x107x107';

	const ADDRESS = 'https://example.test/clip.mp3';

	public function _before(AcceptanceTester $I)
	{
		$this->emptyQueue($I);
		$I->haveMember(self::MEMBER, self::MEMBER_PASS);
	}

	public function _after(AcceptanceTester $I)
	{
		$this->emptyQueue($I);
	}

	public function aMembersMarkupInAMediaAddressStaysOutOfTheApprovalForm(AcceptanceTester $I)
	{
		$I->wantTo('approve a submission whose media address holds markup its submitter may not post');

		$I->loginAsMember(self::MEMBER, self::MEMBER_PASS);
		$I->amOnPage('/submitnews.php');
		$I->submitForm('#dataform', array(
			'submitnews_title'       => self::TITLE,
			'submitnews_item'        => 'Submitted words',
			'submitnews_keywords'    => '',
			'submitnews_summary'     => '',
			'submitnews_description' => '',
			'submitnews_media[0]'    => self::ADDRESS,
			'submitnews_media[1]'    => '<b title="subnewsmarkup">bold</b>',
			'submitnews_media[2]'    => '[html]&lt;i title="subnewsmarkup"&gt;[/html]',
			'cat_id'                 => 1,
		), 'submitnews_submit');

		$id = $I->grabFromDatabase('e107_submitnews', 'submitnews_id', array('submitnews_title' => self::TITLE));
		$I->assertNotEmpty($id, 'the submission has to reach the queue for this to be testing anything');

		$I->resetAllCookies();
		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/newspost.php?mode=main&action=create&sub='.$id);
		$body = $I->grabValueFrom('textarea[name=news_body]');

		$I->assertStringContainsString('Submitted words', $body);
		$I->assertStringContainsString(self::ADDRESS, $body, 'the address itself has to reach the form');
		$I->assertStringNotContainsString('<b ', $body);
		$I->assertStringNotContainsString('<i ', $body);
		$I->assertStringNotContainsString('[html]', $body);
	}

	/**
	 * Remove this test's own rows, and no others; floodprotect reads the newest row in the table whoever wrote it.
	 *
	 * @param AcceptanceTester $I
	 * @return void
	 */
	private function emptyQueue(AcceptanceTester $I)
	{
		$statement = $I->getDbModule()->_getDbh()
			->prepare('DELETE FROM e107_submitnews WHERE submitnews_title = ?');
		$statement->execute(array(self::TITLE));
	}
}

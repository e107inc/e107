<?php

/**
 * What a page of the admin area only shows stays as it is, whichever button is pressed there.
 */
class AdminReadOnlyFieldCest
{
	const COLUMN = 'user_k4town';

	const MEMBER = 'k4member';

	const PASSWORD = 'k4password';

	const ROUTE_ACCOUNT = '/e107_admin/users.php?mode=main&action=edit&readonly=1&iframe=1&id=';

	const ROUTE_CATEGORY = '/e107_admin/image.php?mode=cat&action=edit&id=';

	public function _after(AcceptanceTester $I)
	{
		$dbh = $I->getDbModule()->_getDbh();

		if($dbh->query("SHOW COLUMNS FROM e107_user_extended LIKE '".self::COLUMN."'")->fetch())
		{
			$dbh->exec('ALTER TABLE e107_user_extended DROP COLUMN '.self::COLUMN);
		}
	}

	public function theAccountWindowOfAnAdminListOnlyShowsTheAccount(AcceptanceTester $I)
	{
		$member = $this->haveMemberFromATown($I);

		$I->loginAsAdmin();
		$I->amOnPage(self::ROUTE_ACCOUNT.$member);

		$I->see(self::MEMBER.'@example.com');
		$I->see('Zaragoza');
		$I->dontSeeElement("//*[starts-with(@name, 'user_') or starts-with(@name, 'etrigger_')]");
	}

	public function anUpdateSentFromTheAccountWindowLeavesTheAccountAsItIs(AcceptanceTester $I)
	{
		$member = $this->haveMemberFromATown($I);
		$password = $I->grabFromDatabase('e107_user', 'user_password', array('user_id' => $member));

		$I->loginAsAdmin();
		$token = $I->grabFreshAdminToken('/e107_admin/users.php?mode=main&action=edit&id='.$member);
		$I->sendPostRequest(self::ROUTE_ACCOUNT.$member, array(
			'e-token'         => $token,
			'user_name'       => self::MEMBER,
			'user_loginname'  => self::MEMBER,
			'user_email'      => self::MEMBER.'@example.com',
			'user_password'   => $password,
			'user_signature'  => 'sent from the window',
			self::COLUMN      => 'Zaragoza',
			'etrigger_submit' => 'update',
			'submit_value'    => $member,
		));

		$I->seeInDatabase('e107_user', array('user_id' => $member, 'user_password' => $password, 'user_signature' => ''));
		$I->seeInDatabase('e107_user_extended', array('user_extended_id' => $member, self::COLUMN => 'Zaragoza'));
		$I->loginAsMember(self::MEMBER, self::PASSWORD);
	}

	public function aReadOnlyTextIsStoredAsItWasWhenItsFormIsSaved(AcceptanceTester $I)
	{
		$text = 'k4 &lt;b&gt;bold&lt;/b&gt; &amp; &quot;5&quot; &lt; 6';
		$category = $I->haveInDatabase('e107_core_media_cat', array('media_cat_owner' => 'k4', 'media_cat_category' => $text, 'media_cat_title' => 'k4 before', 'media_cat_sef' => 'k4-before', 'media_cat_diz' => '', 'media_cat_class' => 0, 'media_cat_image' => '', 'media_cat_order' => 0));

		$I->loginAsAdmin();
		$I->amOnPage(self::ROUTE_CATEGORY.$category);
		$I->see('k4 <b>bold</b> & "5" < 6');
		$I->submitForm(array('xpath' => "//form[.//input[@name='media_cat_title']]"), array('media_cat_title' => 'k4 after'), 'etrigger_submit');

		$I->seeInDatabase('e107_core_media_cat', array('media_cat_id' => $category, 'media_cat_title' => 'k4 after', 'media_cat_category' => $text));
	}

	/**
	 * @param AcceptanceTester $I
	 * @return int user_id of a member who has filled in a profile field
	 */
	private function haveMemberFromATown(AcceptanceTester $I)
	{
		$I->getDbModule()->_getDbh()->exec('ALTER TABLE e107_user_extended ADD '.self::COLUMN.' TEXT');

		$I->haveInDatabase('e107_user_extended_struct', \Test\Rows::userExtendedStruct(array(
			'user_extended_struct_name'       => substr(self::COLUMN, 5),
			'user_extended_struct_text'       => 'Town k4',
			'user_extended_struct_type'       => 1,
			'user_extended_struct_write'      => 253,
			'user_extended_struct_applicable' => 253,
		)));

		$member = $I->haveMember(self::MEMBER, self::PASSWORD);
		$I->haveInDatabase('e107_user_extended', array('user_extended_id' => $member, self::COLUMN => 'Zaragoza'));

		return $member;
	}
}

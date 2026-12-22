<?php

/**
 * An administrator logged in as a member sees the member's stored name and address as text.
 */
class LoginAsMemberAddressCest
{
	const ADDRESS = '"<i/data-mail=1>"@example.com';

	/** @var int */
	private $member;

	/** @var string */
	private $name;

	public function _before(AcceptanceTester $I)
	{
		$this->name = 'as'.uniqid().'<i data-name=1>" data-name="1';
		$this->member = $I->haveMember('as'.uniqid(), 'CorrectHorse1', array('user_name' => $this->name, 'user_email' => self::ADDRESS));

		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/users.php?mode=main&action=list');
		$token = $I->grabAttributeFrom('input[name="e-token"]', 'value');
		$I->sendPostRequest('/e107_admin/users.php?mode=main&action=list', array('e-token' => $token, 'useraction' => 'loginas', 'userid' => $this->member));
	}

	public function theAdminAreaShowsTheNameAndAddressAsText(AcceptanceTester $I)
	{
		$I->amOnPage('/e107_admin/admin.php');

		$I->see($this->name.' ('.self::ADDRESS.')', '.s-message-item');
		$I->dontSeeElement('.s-message-item [data-name]');
		$I->dontSeeElement('.s-message-item [data-mail]');
	}

	public function theMembersProfileShowsTheAddressAsText(AcceptanceTester $I)
	{
		$I->amOnPage('/user.php?id.'.$this->member);

		$I->see(self::ADDRESS);
		$I->dontSeeElement('[data-mail]');
	}

	public function theContactFormKeepsTheNameInItsField(AcceptanceTester $I)
	{
		$I->amOnPage('/contact.php');

		$I->seeInField('#contactName', $this->name);
		$I->dontSeeElement('#contactName[data-name]');
	}
}

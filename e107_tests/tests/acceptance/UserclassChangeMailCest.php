<?php

/**
 * The mail that tells a member about their new classes; with debugging on, the page shows it to the main administrator instead of sending it.
 */
class UserclassChangeMailCest
{
	const MEMBER = 'userclasschangemailcest';

	public function _before(AcceptanceTester $I)
	{
		$I->resetFloodProtection();
	}

	public function itNamesTheMemberAsText(AcceptanceTester $I)
	{
		$this->changeClassesOf($I, '<em class="mailed">Ann</em>');

		$I->see('Dear <em class="mailed">Ann</em>,');
		$I->dontSeeInSource('<em class="mailed">');
	}

	public function itWritesAnOrdinaryNameAsItAlwaysHas(AcceptanceTester $I)
	{
		$this->changeClassesOf($I, "Ann & Bob O'Neill");

		$I->seeInSource("Dear Ann & Bob O'Neill,");
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $name the member's stored name
	 */
	private function changeClassesOf(AcceptanceTester $I, $name)
	{
		$id = $I->haveMember(self::MEMBER, self::MEMBER, array('user_name' => $name));
		$page = '/e107_admin/users.php?mode=main&action=userclass&id='.$id;

		$I->loginAsAdmin();
		$I->setCookie('e107_debug_level', 'level=255');
		$I->amOnPage($page);
		$I->sendPostRequest($page, array(
			'e-token'              => $I->grabToken(),
			'userid'               => $id,
			'userclass'            => array('+2'),
			'notifyuser'           => 1,
			'etrigger_updateclass' => 1,
		));
		$I->see('Email Debugger active');
	}
}

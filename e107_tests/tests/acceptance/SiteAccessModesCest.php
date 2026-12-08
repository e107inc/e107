<?php

/**
 * What members-only mode, maintenance mode and the forced profile update answer on index.php, to the page the route table claims and to the addresses it leaves to the legacy path.
 */
class SiteAccessModesCest
{
	const ROUTE = '/index.php?logout';
	const QUESTION = 'Are you sure you want to log out?';

	const FRONT_PAGE = '/index.php';
	const NEWS = '/news';
	const NOT_FOUND_ROUTE = '/system/error/notfound';
	const NO_SUCH_ADDRESS = '/e107-tests-no-such-address';

	const LOGIN = '/login.php';
	const CLOSED = '/sitedown.php';
	const COMPLETE_THE_PROFILE = '/usersettings.php?update';

	/** e_UC_ADMIN */
	const CLASS_ADMIN = 254;

	const MEMBER = 'accessmodes';
	const MEMBER_PASSWORD = 'accessmodes-pw';

	public function _after(AcceptanceTester $I)
	{
		$I->startFollowingRedirects();
		$I->resetAllCookies();
		$I->restoreSitePrefs();
	}

	public function aMembersOnlySiteSendsAGuestToLogInFromEveryAddress(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('membersonly_enabled', 1);

		$this->seeEachSentTo($I, $this->everyAddress(), 302, self::LOGIN);
	}

	public function aMembersOnlySiteAnswersAMemberAsAnyOther(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('membersonly_enabled', 1);
		$this->amAMember($I);

		$this->seeEveryAddressAnswered($I);
	}

	public function maintenanceSendsAGuestToTheClosedPageFromEveryAddress(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('maintainance_flag', self::CLASS_ADMIN);

		$this->seeEachSentTo($I, $this->everyAddress(), 307, self::CLOSED);
	}

	public function maintenanceSendsAMemberOutsideTheAllowedClassToTheClosedPageEvenFromTheLogoutQuestion(AcceptanceTester $I)
	{
		$this->amAMember($I);
		$I->haveSitePrefUntilAfter('maintainance_flag', self::CLASS_ADMIN);

		$this->seeEachSentTo($I, $this->everyAddress(), 307, self::CLOSED);
	}

	public function maintenanceAnswersAMainAdministratorAsAnyOtherTime(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
		$I->haveSitePrefUntilAfter('maintainance_flag', self::CLASS_ADMIN);

		$this->seeEveryAddressAnswered($I);
	}

	/**
	 * The logout question is the one exception, which {@see ForcedLogoutCsrfCest::aMemberWithAnIncompleteProfileIsStillAsked()} holds.
	 */
	public function aMemberWhoMustCompleteTheProfileIsSentToItFromThePagesTheLegacyPathAnswers(AcceptanceTester $I)
	{
		$I->amSignedInWithAnIncompleteProfile(self::MEMBER, self::MEMBER_PASSWORD);

		$this->seeEachSentTo($I, $this->pages(), 302, self::COMPLETE_THE_PROFILE);
	}

	/**
	 * error.php keeps this demand off its own pages, which {@see ErrorPhpFlagsCest} holds; the error pages index.php serves do not.
	 */
	public function aMemberWhoMustCompleteTheProfileIsSentToItEvenFromAnErrorPageThatIndexPhpServes(AcceptanceTester $I)
	{
		$I->amSignedInWithAnIncompleteProfile(self::MEMBER, self::MEMBER_PASSWORD);

		$this->seeEachSentTo($I, $this->errorPages(), 302, self::COMPLETE_THE_PROFILE);
	}

	/**
	 * @param AcceptanceTester $I
	 * @return void
	 */
	private function amAMember(AcceptanceTester $I)
	{
		$I->haveMember(self::MEMBER, self::MEMBER_PASSWORD);
		$I->loginAsMember(self::MEMBER, self::MEMBER_PASSWORD);
	}

	/**
	 * @return int[] by address, the status of the front page and of a page a plugin's e_url rule includes
	 */
	private function pages()
	{
		return array(self::FRONT_PAGE => 200, self::NEWS => 200);
	}

	/**
	 * @return int[] by address, the status of a page the front controller dispatches and of an address nobody answers
	 */
	private function errorPages()
	{
		return array(self::NOT_FOUND_ROUTE => 404, self::NO_SUCH_ADDRESS => 404);
	}

	/**
	 * @return int[] by address, the status each has when no mode stands in the way
	 */
	private function everyAddress()
	{
		return array(self::ROUTE => 200) + $this->pages() + $this->errorPages();
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int[] $statusByAddress
	 * @param int $status
	 * @param string $destination
	 * @return void
	 */
	private function seeEachSentTo(AcceptanceTester $I, array $statusByAddress, $status, $destination)
	{
		foreach(array_keys($statusByAddress) as $address)
		{
			$this->seeAnswer($I, $address, $status, $destination);
		}
	}

	/**
	 * @param AcceptanceTester $I
	 * @return void
	 */
	private function seeEveryAddressAnswered(AcceptanceTester $I)
	{
		foreach($this->everyAddress() as $address => $status)
		{
			$this->seeAnswer($I, $address, $status);
		}

		$I->amOnPage(self::ROUTE);
		$I->seeInSource(self::QUESTION);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $address
	 * @param int $status
	 * @param string|null $destination where the answer sends the visitor, when it sends them anywhere
	 * @return void
	 */
	private function seeAnswer(AcceptanceTester $I, $address, $status, $destination = null)
	{
		$I->stopFollowingRedirects();
		$I->amOnPage($address);

		$I->seeResponseCodeIs($status);
		if($destination !== null)
		{
			$I->seeRedirectTo($destination);
		}

		$I->startFollowingRedirects();
	}
}

<?php

/**
 * What members-only mode, maintenance mode and the forced profile update answer on index.php, to the page the route table claims and to the addresses it leaves to the legacy path.
 *
 * A members-only site also lets a guest reach the passkey sign-in, while passkeys can be used.
 */
class SiteAccessModesCest
{
	use \Test\PasskeyTables;

	const ROUTE = '/index.php?logout';
	const QUESTION = 'Are you sure you want to log out?';

	const FRONT_PAGE = '/index.php';
	const NEWS = '/news';
	const NOT_FOUND_ROUTE = '/system/error/notfound';
	const NO_SUCH_ADDRESS = '/e107-tests-no-such-address';

	const PASSKEY_SIGN_IN = '/index.php?passkey';
	const PASSKEY_FORM = "<form id='passkey-signin'";
	const PASSKEY_PROBE = 'e107_tests_site_access_passkey_probe.php';
	const PASSKEY_SCRIPT = 'js/core/passkey.js';

	const NEWS_TITLE = 'SiteAccessModesNewsForEveryone';
	const TAG = 'SiteAccessModesTag';
	const SITELINK = 'SiteAccessModesLink';

	/** What the default theme's layout draws around a page, as it shows in the source */
	const LAYOUT = array(
		'news'     => self::NEWS_TITLE,
		'archive'  => "id='news-archive-",
		'tags'     => self::TAG,
		'sitelink' => self::SITELINK,
		'footer'   => '<footer class="footer',
	);

	const LOGIN = '/login.php';
	const CLOSED = '/sitedown.php';
	const COMPLETE_THE_PROFILE = '/usersettings.php?update';

	/** e_UC_ADMIN */
	const CLASS_ADMIN = 254;

	const MEMBER = 'accessmodes';
	const MEMBER_PASSWORD = 'accessmodes-pw';

	/** @var string the Host the suite visits and the site's path below it */
	private $passkeyAddress = '';

	public function _after(AcceptanceTester $I)
	{
		$I->startFollowingRedirects();
		$I->resetAllCookies();
		$I->restoreSitePrefs();
		$I->dropPluginProbe();
		$this->dropThePasskeyTables($I);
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

	public function aMembersOnlySiteLetsAGuestReachThePasskeySignIn(AcceptanceTester $I)
	{
		$this->haveASiteThatCanUsePasskeys($I);
		$I->haveSitePrefUntilAfter('membersonly_enabled', 1);

		foreach(array(self::PASSKEY_SIGN_IN, '/?passkey', self::PASSKEY_SIGN_IN.'&x=1') as $address)
		{
			$this->seeAnswer($I, $address, 200);
			$I->seeInSource(self::PASSKEY_FORM);
		}

		$I->sendPostRequest(self::PASSKEY_SIGN_IN, $this->aPasskeyAnswer($I));
		$I->seeResponseCodeIs(200);
		$I->seeInSource(self::PASSKEY_FORM);
	}

	public function aMembersOnlySiteDrawsThePasskeySignInWithoutTheLayoutAsItDrawsTheLoginPage(AcceptanceTester $I)
	{
		$this->haveASiteThatCanUsePasskeys($I);
		$this->haveTheDefaultThemeDrawEverythingAGuestMaySee($I);
		$I->haveSitePrefUntilAfter('membersonly_enabled', 1);

		foreach(array(self::PASSKEY_SIGN_IN, self::PASSKEY_SIGN_IN.'&x=1') as $address)
		{
			$this->seeAnswer($I, $address, 200);
			$this->seeThePasskeySignInWithoutTheLayout($I, $address);
		}
	}

	public function anOpenSiteDrawsThePasskeySignInWithoutTheLayoutToo(AcceptanceTester $I)
	{
		$this->haveASiteThatCanUsePasskeys($I);
		$this->haveTheDefaultThemeDrawEverythingAGuestMaySee($I);

		$this->seeAnswer($I, self::PASSKEY_SIGN_IN, 200);
		$this->seeThePasskeySignInWithoutTheLayout($I, self::PASSKEY_SIGN_IN);
	}

	public function aMembersOnlySiteDrawsThePasskeySignInWithoutTheLayoutWhateverTheLoginTemplateSays(AcceptanceTester $I)
	{
		$this->haveASiteThatCanUsePasskeys($I);
		$this->haveTheDefaultThemeDrawEverythingAGuestMaySee($I);
		$I->haveThemeFixture('login_in_the_layout', 'bootstrap5');
		$I->haveSitePrefUntilAfter('membersonly_enabled', 1);

		foreach(array(self::PASSKEY_SIGN_IN, self::PASSKEY_SIGN_IN.'&x=1') as $address)
		{
			$this->seeAnswer($I, $address, 200);
			$this->seeThePasskeySignInWithoutTheLayout($I, $address);
		}
	}

	public function anOpenSiteDrawsThePasskeySignInWithoutTheLayoutWhateverTheLoginTemplateSays(AcceptanceTester $I)
	{
		$this->haveASiteThatCanUsePasskeys($I);
		$this->haveTheDefaultThemeDrawEverythingAGuestMaySee($I);
		$I->haveThemeFixture('login_in_the_layout', 'bootstrap5');

		foreach(array(self::PASSKEY_SIGN_IN, self::PASSKEY_SIGN_IN.'&x=1') as $address)
		{
			$this->seeAnswer($I, $address, 200);
			$this->seeThePasskeySignInWithoutTheLayout($I, $address);
		}
	}

	public function aMembersOnlySiteSendsAGuestToLogInFromEveryOtherAddressThatNamesPasskeys(AcceptanceTester $I)
	{
		$this->haveASiteThatCanUsePasskeys($I);
		$I->haveSitePrefUntilAfter('membersonly_enabled', 1);

		$addresses = array('/index.php?passkeys', '/index.php?passkeys&passkey', '/index.php?passkey=1', '/index.php?passkeyx', '/index.php?Passkey', '/index.php?news&passkey', '/news.php?passkey');
		$this->seeEachSentTo($I, array_fill_keys($addresses, 302), 302, self::LOGIN);
		$this->seeEachSentTo($I, $this->everyAddress(), 302, self::LOGIN);
	}

	public function aMembersOnlySiteSendsAGuestToLogInFromThePasskeySignInWhilePasskeysCannotBeUsed(AcceptanceTester $I)
	{
		$this->haveASiteThatCanUsePasskeys($I);
		$I->haveSitePrefUntilAfter('membersonly_enabled', 1);

		$I->haveSitePrefUntilAfter('passkeys', 0);
		$this->seeAnswer($I, self::PASSKEY_SIGN_IN, 302, self::LOGIN);

		$I->haveSitePrefUntilAfter('passkeys', 1);
		$this->seeAnswer($I, self::PASSKEY_SIGN_IN, 200);
		$I->haveSitePrefUntilAfter('siteurl', $this->passkeySiteUrl('http'));
		$this->seeAnswer($I, self::PASSKEY_SIGN_IN, 302, self::LOGIN);
	}

	public function maintenanceSendsAGuestToTheClosedPageFromEveryAddress(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('maintainance_flag', self::CLASS_ADMIN);

		$this->seeEachSentTo($I, $this->everyAddress(), 307, self::CLOSED);
	}

	public function maintenanceSendsAGuestToTheClosedPageFromThePasskeySignIn(AcceptanceTester $I)
	{
		$this->haveASiteThatCanUsePasskeys($I);
		$answer = $this->aPasskeyAnswer($I);
		$I->haveSitePrefUntilAfter('maintainance_flag', self::CLASS_ADMIN);

		$this->seeAnswer($I, self::PASSKEY_SIGN_IN, 307, self::CLOSED);

		$I->stopFollowingRedirects();
		$I->sendPostRequest(self::PASSKEY_SIGN_IN, $answer);
		$I->seeResponseCodeIs(307);
		$I->seeRedirectTo(self::CLOSED);
		$I->startFollowingRedirects();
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
	 * Switches passkeys on, with the address the suite visits as the Site URL, and makes the tables the site lacks, until the test ends.
	 *
	 * @param AcceptanceTester $I
	 * @return void
	 */
	private function haveASiteThatCanUsePasskeys(AcceptanceTester $I)
	{
		$this->haveThePasskeyTables($I, self::PASSKEY_PROBE);

		if(!preg_match('/^PROBE_OK address (\S+)$/m', $I->probe('act=address'), $address))
		{
			throw new RuntimeException('The probe did not name its address.');
		}

		$this->passkeyAddress = $address[1];
		$I->haveSitePrefUntilAfter('siteurl', $this->passkeySiteUrl('https'));
		$I->haveSitePrefUntilAfter('passkeys', 1);
	}

	/**
	 * The default theme, with a sitelink and a news item for everyone and, in the footer every layout draws, the menus that list its title and its tag, until the test ends.
	 *
	 * @param AcceptanceTester $I
	 * @return void
	 */
	private function haveTheDefaultThemeDrawEverythingAGuestMaySee(AcceptanceTester $I)
	{
		$I->haveSiteTheme('bootstrap5');
		$I->havePluginInstalled('tagcloud');
		$I->haveInDatabase('e107_news', \Test\Rows::publishedNews(self::NEWS_TITLE, array('news_meta_keywords' => self::TAG)));
		$I->haveInDatabase('e107_links', array('link_name' => self::SITELINK, 'link_url' => 'page.php', 'link_description' => '', 'link_button' => '', 'link_category' => 1, 'link_order' => 99, 'link_parent' => 0, 'link_open' => 0, 'link_class' => '0', 'link_function' => '', 'link_sefurl' => '', 'link_owner' => ''));

		foreach(array('news_archive_menu' => 'news/', 'tagcloud_menu' => 'tagcloud/') as $menu => $path)
		{
			$I->haveInDatabase('e107_menus', \Test\Rows::menu(array('menu_name' => $menu, 'menu_path' => $path, 'menu_location' => 10, 'menu_order' => 1)));
		}
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $address
	 * @return void
	 */
	private function seeThePasskeySignInWithoutTheLayout(AcceptanceTester $I, $address)
	{
		$I->seeInSource(self::PASSKEY_FORM);
		$I->seeInSource(self::PASSKEY_SCRIPT);
		$I->seeInSource("<div id='login-template'>");

		foreach(self::LAYOUT as $part => $source)
		{
			$I->assertStringNotContainsString($source, $I->grabPageSource(), $part.' at '.$address);
		}
	}

	/**
	 * @param string $scheme
	 * @return string the address the suite visits, as a Site URL with $scheme
	 */
	private function passkeySiteUrl($scheme)
	{
		return $scheme.'://'.$this->passkeyAddress;
	}

	/**
	 * @param AcceptanceTester $I
	 * @return string[] a form as the sign-in page posts it, with the session's own form token and an answer that does not sign anyone in
	 */
	private function aPasskeyAnswer(AcceptanceTester $I)
	{
		$I->amOnPage(self::PASSKEY_SIGN_IN);

		return array(
			'e-token'        => $I->grabValueFrom("#passkey-signin input[name='e-token']"),
			'passkey_action' => 'signin',
			'passkey_ticket' => 'expired',
			'passkey_answer' => '{}',
		);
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

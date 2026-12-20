<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\User;

use Test\SoftwareAuthenticator;

/**
 * index.php?passkey as the route table composes it, opened in a booted child.
 */
class PasskeySignInRouteTest extends \Test\Unit
{
	use \Test\MemberRows;
	use \Test\PasskeyFixtures;

	/** PHP for the child that has the theme's login template ask for the login page in the layout */
	const LOGIN_IN_THE_LAYOUT = "e107::setRegistry('core/e107/templates/login/ext', array('page' => array('noiframe' => true))); ";

	const REFUSED = 'You could not be signed in with that passkey.';

	/** @var int */
	private $since;

	/** @var callable */
	private $restorePrefs;

	protected function _before()
	{
		$this->restorePrefs = $this->keepStoredCorePrefs();
		\e107\Security\SealedToken::provision();
		\e107::coreLan('passkey');
		$this->havePasskeyTable();
		$this->since = time();
	}

	protected function _after()
	{
		self::forgetFailedSignInNotesSince($this->since);
		\e107::getDb()->createQueryBuilder()->delete('admin_log')->where('dblog_eventcode', 'USET_10')->where('dblog_datestamp', '>=', $this->since)->execute();
		\e107::getDb()->createQueryBuilder()->delete('user_session')->where('us_created', '>=', $this->since)->execute();
		$this->dropPasskeyTable();
		$this->dropMemberRows();
		call_user_func($this->restorePrefs);
	}

	public function testAGuestIsAskedForAPasskey()
	{
		$page = $this->open(1, 'GET', array(), false);

		self::assertStringNotContainsString('REDIRECTED TO', $page);
		self::assertStringContainsString("<form id='passkey-signin' method='post' action='".e_HTTP."index.php?passkey' data-passkey-ceremony='get' data-passkey-options='", $page);
		self::assertStringContainsString('js/core/passkey.js', $page);
	}

	public function testThePageIsDrawnWithoutTheLayoutBetweenTheSignInViewsHeaderAndFooter()
	{
		$template = \e107::getCoreTemplate('passkey', 'signin', false);

		$page = $this->open(1, 'GET', array(), false);

		self::assertStringContainsString("\nFRAME [1|".$template['header'].'|'.$template['footer']."]", $page);
		$drawn = (string) substr($page, strpos($page, "<div id='login-template'>"));
		$drawn = (string) substr($drawn, 0, strpos($drawn, "\nSIGNED IN AS"));

		self::assertStringContainsString("<form id='passkey-signin'", $drawn);
		self::assertStringNotContainsString('{LOGO', $drawn);
		self::assertSame(substr_count($drawn, '<div'), substr_count($drawn, '</div>'), 'the frame is closed after the box');
	}

	public function testThePageIsDrawnWithoutTheLayoutWhateverTheLoginTemplateSays()
	{
		$template = \e107::getCoreTemplate('passkey', 'signin', false);

		$page = $this->open(1, 'GET', array(), false, true, self::LOGIN_IN_THE_LAYOUT);

		self::assertStringContainsString("\nFRAME [1|".$template['header'].'|'.$template['footer']."]", $page);
		self::assertStringContainsString("<div id='login-template'>", $page);
		self::assertStringContainsString("<form id='passkey-signin'", $page);
	}

	public function testAPageThatDoesNotAskIsDrawnInTheLayout()
	{
		$page = $this->open(1, 'GET', array(), true, true, '', 'passkeys');

		self::assertStringNotContainsString('REDIRECTED TO', $page);
		self::assertStringContainsString(LAN_PASSKEY_CAPTION, $page);
		self::assertStringContainsString("\nFRAME [none]", $page);
	}

	public function testARefusalIsShownOnceInThePage()
	{
		foreach(array('', self::LOGIN_IN_THE_LAYOUT) as $seed)
		{
			$page = $this->open(1, 'POST', $this->answered(new SoftwareAuthenticator(-7), true), false, true, $seed);
			$form = (string) substr($page, strpos($page, "<form id='passkey-signin'"));

			self::assertSame(1, substr_count($page, self::REFUSED), $page);
			self::assertStringContainsString(self::REFUSED, $form, 'the page draws it');
		}
	}

	public function testWithTheSwitchOffEveryRequestLeadsToTheLoginPage()
	{
		foreach(array('GET' => array(), 'POST' => array('passkey_ticket' => 't', 'passkey_answer' => '{}')) as $method => $form)
		{
			self::assertMatchesRegularExpression('#REDIRECTED TO \S*login\.php\n#', $this->open(0, $method, $form, false), $method);
		}
	}

	public function testASignedInVisitorGoesOnToTheLoginPage()
	{
		self::assertMatchesRegularExpression('#REDIRECTED TO \S*login\.php\n#', $this->open(1, 'GET', array(), true));
	}

	public function testAPasskeySignsTheGuestIn()
	{
		$authenticator = new SoftwareAuthenticator(-7);
		$member = $this->haveMemberNamed('Passkey Route', 'pk_route_member');
		$this->enrol($this->examplePasskeys(true), $member, $authenticator, 'Phone');
		$failures = count(self::failedSignInNotes());

		$page = $this->open(1, 'POST', $this->answered($authenticator), false);

		self::assertStringContainsString('REDIRECTED TO '.e_HTTP."index.php?passkey\n", $page);
		self::assertStringContainsString('SIGNED IN AS '.$member, $page);
		self::assertSame($failures, count(self::failedSignInNotes()));
		self::assertGreaterThan(0, $this->examplePasskeys(true)->getPasskeysOf($member)[0]->getLastUsed(), 'the sign-in is recorded on the passkey');
	}

	public function testARefusedAnswerShowsTheGenericMessageAndCountsAFailedSignIn()
	{
		$failures = count(self::failedSignInNotes());

		$page = $this->open(1, 'POST', $this->answered(new SoftwareAuthenticator(-7), true), false);

		self::assertStringNotContainsString('REDIRECTED TO', $page);
		self::assertStringContainsString(self::REFUSED, $page);
		self::assertStringContainsString("<form id='passkey-signin'", $page);
		self::assertStringContainsString('SIGNED IN AS 0', $page);
		self::assertStringContainsString("LOGINMESSAGE []", $page, 'a login menu beside the page repeats no refusal');
		self::assertSame($failures + 1, count(self::failedSignInNotes()));
	}

	public function testAnExpiredFormAsksToTryAgainAndCountsNothing()
	{
		$failures = count(self::failedSignInNotes());

		foreach(array(array('e-token' => 'not the token'), array()) as $token)
		{
			$page = $this->open(1, 'POST', $token + $this->answered(new SoftwareAuthenticator(-7), true), false, false);

			self::assertStringContainsString(LAN_PASSKEY_FORM_EXPIRED, $page);
			self::assertStringContainsString("<form id='passkey-signin'", $page);
		}

		$page = $this->open(1, 'POST', array('passkey_ticket' => 'not a ticket', 'passkey_answer' => '{}'), false);

		self::assertStringContainsString(LAN_PASSKEY_FORM_EXPIRED, $page);
		self::assertSame($failures, count(self::failedSignInNotes()));
	}

	/**
	 * Asks a booted child for the sign-in page, and answers the ceremony it begins.
	 *
	 * @param SoftwareAuthenticator $authenticator
	 * @param bool $unknown whether to answer with a passkey nobody stored
	 * @return array the form the page's script posts, but for the e-token
	 */
	private function answered(SoftwareAuthenticator $authenticator, $unknown = false)
	{
		$page = $this->open(1, 'GET', array(), false);

		preg_match("#data-passkey-options='([^']*)'#", $page, $options);
		preg_match("#name='passkey_ticket' value='([^']*)'#", $page, $ticket);
		self::assertNotEmpty($ticket, $page);
		$options = json_decode(html_entity_decode($options[1], ENT_QUOTES, 'UTF-8'), true);

		if($unknown)
		{
			$authenticator->create('example.org', 'https://example.org', 'AAAAAAAAAAAAAAAAAAAAAA', 'nobody');
		}

		return array(
			'passkey_action' => 'signin',
			'passkey_ticket' => html_entity_decode($ticket[1], ENT_QUOTES, 'UTF-8'),
			'passkey_answer' => $authenticator->get($options['rpId'], 'https://example.org', $options['challenge']),
		);
	}

	/**
	 * Opens index.php?passkey at the Site URL, and prints each redirect instead of sending it, then who is signed in and the frame the page asked for.
	 *
	 * @param int $switch the passkeys preference
	 * @param string $method
	 * @param array $form
	 * @param bool $signedIn whether the visitor is the main administrator, or a guest
	 * @param bool $withToken whether a form that names no e-token is posted with the session's
	 * @param string $seed more PHP run before the page
	 * @param string $query the page's query string
	 * @return string
	 */
	private function open($switch, $method, array $form, $signedIn, $withToken = true, $seed = '', $query = 'passkey')
	{
		$setup = "e107::getConfig()->set('passkeys', ".$switch.")->set('siteurl', 'https://example.org/'); \$_SERVER['HTTP_HOST'] = 'example.org'; ";
		$setup .= $signedIn ? '' : "e107::setRegistry('core/e107/current_user', new e_user()); ";
		$setup .= self::seededRequest($method, $query, $form, $withToken);
		$setup .= 'register_shutdown_function(function () { echo "\nSIGNED IN AS ", (int) e107::getUser()->getId(), "\nLOGINMESSAGE [", defset("LOGINMESSAGE", "undefined"), "]\nFRAME [", defined("e_IFRAME") ? e_IFRAME."|".e_IFRAME_HEADER."|".e_IFRAME_FOOTER : "none", "]\n"; }); ';
		$setup .= self::printedRedirects();

		return $this->openAdminPage('index.php', $query, '0', $setup.$seed, array('e_ADMIN_AREA' => false));
	}
}

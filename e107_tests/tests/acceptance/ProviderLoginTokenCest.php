<?php

/**
 * A social login begins at system/xup/login and nowhere else: the front controller starts no handshake of its own for a ?provider= on another page, whoever asks and whatever token they bring.
 *
 * Redirects are not followed, because a handshake leaves the site and the provider cannot be reached from here.
 */
class ProviderLoginTokenCest
{
	const PROBE_FILE = 'e107_tests_xup_token_probe.php';

	/** A page the front controller renders itself; the front page may be a legacy script it only includes. */
	const ROUTE = '/index.php?route=system/error/notfound';

	const PROVIDER = 'Facebook';

	/** @var string a CSRF token minted for this client */
	private $token = '';

	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('social');

		$I->haveProbe(self::PROBE_FILE, $this->probeSource());

		$this->token = $I->haveSocialLogin(array(self::PROVIDER => array(
			'keys' => array('id' => 'e107testsclientid', 'secret' => 'e107testsclientsecret'),
		)));

		$I->stopFollowingRedirects();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->startFollowingRedirects();
		$I->dropSocialLogin();
		$I->dropPluginProbe();
	}

	public function anotherPageBeginsNoHandshakeWithoutAToken(AcceptanceTester $I)
	{
		$I->amOnPage(self::ROUTE.'&provider='.self::PROVIDER);

		$I->seeNoRedirectTo('facebook.com');
		$I->assertSame('', $this->authorizationState($I));
	}

	public function anotherPageBeginsNoHandshakeWithATokenEither(AcceptanceTester $I)
	{
		$I->amOnPage(self::ROUTE.'&provider='.self::PROVIDER.'&e-token='.urlencode($this->token));

		$I->seeNoRedirectTo('facebook.com');
		$I->assertSame('', $this->authorizationState($I));
	}

	public function theSocialLoginAddressBeginsOne(AcceptanceTester $I)
	{
		$I->amOnPage('/index.php?route=system/xup/login&provider='.self::PROVIDER.'&e-token='.urlencode($this->token));

		$I->assertNotSame('', $this->authorizationState($I), 'The handshake has to be possible, or the refusals above prove nothing');
	}

	/**
	 * What Hybridauth stored for the provider on the last request, read back
	 * through the probe because it lives in the PHP session rather than in any
	 * response. Empty when no handshake was begun.
	 *
	 * @param AcceptanceTester $I
	 * @return string
	 */
	private function authorizationState(AcceptanceTester $I)
	{
		preg_match('#^STATE:(.*)$#m', $I->probe('act=state'), $match);

		return isset($match[1]) ? trim($match[1]) : '';
	}

	/**
	 * @return string
	 */
	private function probeSource()
	{
		return <<<'PHP'
<?php
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}

header('Content-Type: text/plain');

$act = isset($_GET['act']) ? $_GET['act'] : '';

switch($act)
{
	case 'state':
		$state = '';
		$store = isset($_SESSION['HYBRIDAUTH::STORAGE']) ? $_SESSION['HYBRIDAUTH::STORAGE'] : array();
		foreach($store as $key => $value)
		{
			if(strpos($key, 'authorization_state') !== false) $state = $value;
		}
		echo "PROBE_OK state\n";
		echo 'STATE:'.$state."\n";
		break;
}
PHP;
	}
}

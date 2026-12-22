<?php

namespace Helper;

/**
 * Social login switched on for a test, providers connected in the browser's session as a completed sign-in leaves them, and whoever that signs in, all through one probe; {@see SocialLoginFixture::dropSocialLogin()} switches it off again.
 */
class SocialLoginFixture extends AppFixture
{
	const PROBE_FILE = 'e107_tests_social_login_probe.php';

	const VETO_PLUGIN = 'e107tests_signin_veto';

	const ANNOUNCED = 'e107tests_xup_login_announced';

	/** @var string[] providers switched on for the running test */
	private $providers = array();

	/** @var string[] social plugin preferences set for the running test */
	private $prefs = array();

	/** @var bool */
	private $vetoed = false;

	/** @var bool */
	private $probeWritten = false;

	/**
	 * @param array $providers provider name => its settings, which need not say 'enabled'
	 * @return string the e-token the request that switched social login on minted for this client
	 */
	public function haveSocialLogin(array $providers)
	{
		$this->providers = array_merge($this->providers, array_keys($providers));

		preg_match('#^TOKEN:(.*)$#m', $this->probe('enable', array('providers' => $providers)), $match);

		return trim($match[1]);
	}

	/**
	 * @param string $name a social plugin preference
	 * @param mixed $value
	 * @return void
	 */
	public function haveSocialLoginPref($name, $value)
	{
		$this->prefs[] = $name;
		$this->probe('pref', array('name' => $name, 'value' => $value));
	}

	/**
	 * Only an OpenID provider (Steam, PaypalOpenID, ...) takes the stored profile as a finished sign-in without asking its server.
	 *
	 * @param string $provider
	 * @param string $identifier what the provider calls the member
	 * @param string $displayName
	 * @param string $email
	 * @return void
	 */
	public function haveProviderConnected($provider, $identifier, $displayName, $email = '')
	{
		$this->probe('connect', array('provider' => $provider, 'identifier' => $identifier, 'name' => $displayName, 'email' => $email));
	}

	/**
	 * Every sign-in is then refused by a plugin's user_validlogin listener, and the same plugin counts each user_xup_login event {@see SocialLoginFixture::grabAnnouncedSocialSignIns()}.
	 *
	 * @return void
	 */
	public function haveSignInsRefusedByAPlugin()
	{
		$this->app()->writeAppFile('e107_plugins/'.self::VETO_PLUGIN.'/e_event.php', self::vetoSource());
		$this->vetoed = true;
		$this->probe('veto', array('plugin' => self::VETO_PLUGIN));
	}

	/**
	 * @return array the signed-in member as array('id' => int, 'name' => string), id 0 and name '' for a guest
	 * @throws \RuntimeException when the page does not answer, as none does for a banned member
	 */
	public function grabSignedInMember()
	{
		$body = $this->probe('whoami');

		preg_match('#^ID:(.*)$#m', $body, $id);
		preg_match('#^NAME:(.*)$#m', $body, $name);

		return array('id' => (int) trim($id[1]), 'name' => trim($name[1]));
	}

	/**
	 * @return int how many user_xup_login events this browser's session has seen since {@see SocialLoginFixture::haveSignInsRefusedByAPlugin()}
	 */
	public function grabAnnouncedSocialSignIns()
	{
		preg_match('#^ANNOUNCED:(.*)$#m', $this->probe('announced', array('key' => self::ANNOUNCED)), $announced);

		return (int) trim($announced[1]);
	}

	/**
	 * @return string SITEURL, the address a sign-in's back parameter names to have its messages carried to the next page
	 */
	public function grabSiteUrl()
	{
		preg_match('#^SITEURL:(.*)$#m', $this->probe('siteurl'), $siteUrl);

		return trim($siteUrl[1]);
	}

	/**
	 * @return string the messages the next page would show, as markup on one line; reading them takes them off the queue
	 */
	public function grabQueuedMessages()
	{
		preg_match('#^MESSAGES:(.*)$#m', $this->probe('messages'), $messages);

		return isset($messages[1]) ? trim($messages[1]) : '';
	}

	/**
	 * Call from a Cest's _after(); it starts a fresh cookie jar, so the session's connections and sign-in go with it.
	 *
	 * @return void
	 */
	public function dropSocialLogin()
	{
		$this->app()->resetAllCookies();

		$this->probe('drop', array(
			'providers' => $this->providers,
			'prefs'     => $this->prefs,
			'plugin'    => $this->vetoed ? self::VETO_PLUGIN : '',
		));

		$this->providers = array();
		$this->prefs = array();
		$this->vetoed = false;
	}

	/**
	 * @param string $act
	 * @param array $payload
	 * @return string probe output
	 */
	private function probe($act, array $payload = array())
	{
		if (!$this->probeWritten || AppFileRegistry::wasReaped(self::PROBE_FILE))
		{
			$this->app()->writeAppFile(self::PROBE_FILE, self::probeSource());
			$this->probeWritten = true;
		}

		$browser = $this->browser();
		$browser->amOnPage('/'.self::PROBE_FILE.'?'.ProbeGuard::query().'&act='.$act.'&payload='.urlencode(json_encode($payload)));

		$body = $browser->grabPageSource();

		if (strpos($body, 'PROBE_OK') === false)
		{
			throw new \RuntimeException('Social login probe failed for "'.$act.'": '.trim(strip_tags($body)));
		}

		return $body;
	}

	/**
	 * @return string
	 */
	private static function vetoSource()
	{
		$class = self::VETO_PLUGIN.'_event';
		$announced = self::ANNOUNCED;

		return <<<PHP
<?php

class $class
{
	public function config()
	{
		return array(
			array('name' => 'user_validlogin', 'function' => 'refuse'),
			array('name' => 'user_xup_login', 'function' => 'announced'),
		);
	}

	public function refuse()
	{
		return 'e107tests refuses every sign-in';
	}

	public function announced()
	{
		\$_SESSION['$announced'] = (isset(\$_SESSION['$announced']) ? \$_SESSION['$announced'] : 0) + 1;
	}
}
PHP;
	}

	/**
	 * @return string
	 */
	private static function probeSource()
	{
		return <<<'PHP'
<?php
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');
require_once(e_PLUGIN.'social/includes/social_login_config.php');
$act = isset($_GET['act']) ? $_GET['act'] : '';
$payload = isset($_GET['payload']) ? json_decode($_GET['payload'], true) : array();
$manager = new social_login_config(e107::getConfig('core'));
switch($act)
{
	case 'enable':
		foreach($payload['providers'] as $name => $settings)
		{
			$manager->setProviderConfig($name, array_merge(array('enabled' => 1), (array) $settings));
		}
		$manager->saveConfig();
		$manager->setFlag(social_login_config::ENABLE_BIT_GLOBAL, true);
		echo "PROBE_OK enable\n";
		echo 'TOKEN:'.defset('e_TOKEN')."\n";
		break;
	case 'pref':
		e107::getPlugConfig('social')->set($payload['name'], $payload['value'])->save(false, true, false);
		echo "PROBE_OK pref\n";
		break;
	case 'connect':
		$profile = new Hybridauth\User\Profile();
		$profile->identifier = $payload['identifier'];
		$profile->displayName = $payload['name'];
		$profile->email = $payload['email'];
		$_SESSION['HYBRIDAUTH::STORAGE'][strtolower($payload['provider'].'.user')] = $profile;
		echo "PROBE_OK connect\n";
		break;
	case 'veto':
		e107::getConfig('core')->setPref('e_event_list/'.$payload['plugin'], $payload['plugin'])->save(false, true, false);
		echo "PROBE_OK veto\n";
		break;
	case 'whoami':
		echo "PROBE_OK whoami\n";
		echo 'ID:'.(int) e107::getUser()->getId()."\n";
		echo 'NAME:'.(e107::getUser()->isUser() ? e107::getUser()->getName() : '')."\n";
		break;
	case 'announced':
		echo "PROBE_OK announced\n";
		echo 'ANNOUNCED:'.(isset($_SESSION[$payload['key']]) ? (int) $_SESSION[$payload['key']] : 0)."\n";
		break;
	case 'siteurl':
		echo "PROBE_OK siteurl\n";
		echo 'SITEURL:'.SITEURL."\n";
		break;
	case 'messages':
		echo "PROBE_OK messages\n";
		echo 'MESSAGES:'.str_replace(array("\r", "\n"), ' ', e107::getMessage()->render('default', true))."\n";
		break;
	case 'drop':
		$manager->setFlag(social_login_config::ENABLE_BIT_GLOBAL, false);
		foreach($payload['providers'] as $name)
		{
			$manager->forgetProvider($name);
		}
		$manager->saveConfig();
		$socialPrefs = e107::getPlugConfig('social');
		foreach($payload['prefs'] as $name)
		{
			$socialPrefs->remove($name);
		}
		$socialPrefs->save(false, true, false);
		if(!empty($payload['plugin']))
		{
			e107::getConfig('core')->removePref('e_event_list/'.$payload['plugin'])->save(false, true, false);
		}
		echo "PROBE_OK drop\n";
		break;
}
PHP;
	}
}

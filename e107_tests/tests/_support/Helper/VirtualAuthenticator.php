<?php
namespace Helper;

use Codeception\Module;
use Codeception\TestInterface;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;

/**
 * A WebAuthn authenticator in the test's browser tab, PublicKeyCredential taken away from the tab's pages, or markup put into them, driven over the DevTools protocol and undone after every test, failed or not.
 */
class VirtualAuthenticator extends Module
{
	/**
	 * A platform passkey with user verification: what a phone or laptop with a fingerprint reader offers.
	 */
	const PLATFORM_PASSKEY = array(
		'protocol' => 'ctap2',
		'transport' => 'internal',
		'hasResidentKey' => true,
		'hasUserVerification' => true,
		'isUserVerified' => true,
		'automaticPresenceSimulation' => true,
	);

	/** @var string[] the authenticators this test added, oldest first */
	private $authenticatorIds = array();

	/** @var bool */
	private $environmentEnabled = false;

	/** @var string[] the scripts this test has every new page run first */
	private $scriptIds = array();

	public function _before(TestInterface $test)
	{
		$this->authenticatorIds = array();
		$this->environmentEnabled = false;
		$this->scriptIds = array();
	}

	public function _after(TestInterface $test)
	{
		$this->removeEveryVirtualAuthenticator();

		foreach ($this->scriptIds as $scriptId)
		{
			$this->quietly('Page.removeScriptToEvaluateOnNewDocument', array('identifier' => $scriptId));
		}
		$this->scriptIds = array();
	}

	/**
	 * Add an authenticator to the current tab; the page's next WebAuthn call is answered by it, with no prompt.
	 *
	 * @param array $options DevTools WebAuthn.VirtualAuthenticatorOptions over {@see VirtualAuthenticator::PLATFORM_PASSKEY}, e.g. 'isUserVerified' => false, or 'defaultBackupEligibility' and 'defaultBackupState' => true for a synced passkey
	 * @return string the authenticator's id, which {@see VirtualAuthenticator::grabVirtualCredentials()} takes and defaults to
	 */
	public function haveVirtualAuthenticator(array $options = array())
	{
		if (!$this->environmentEnabled)
		{
			$this->devTools()->execute('WebAuthn.enable', array('enableUI' => false));
			$this->environmentEnabled = true;
		}

		$answer = $this->devTools()->execute('WebAuthn.addVirtualAuthenticator', array(
			'options' => array_merge(self::PLATFORM_PASSKEY, $options),
		));
		$this->authenticatorIds[] = $answer['authenticatorId'];

		return $answer['authenticatorId'];
	}

	/**
	 * The credentials an authenticator holds, as DevTools reports them.
	 *
	 * @param string|null $authenticatorId the latest added when null
	 * @return array[] each with credentialId and userHandle (standard base64), rpId, isResidentCredential, signCount, backupEligibility, backupState and privateKey (PKCS #8, standard base64)
	 */
	public function grabVirtualCredentials($authenticatorId = null)
	{
		$answer = $this->devTools()->execute('WebAuthn.getCredentials', array(
			'authenticatorId' => $this->authenticatorId($authenticatorId),
		));

		return $answer['credentials'];
	}

	/**
	 * Take PublicKeyCredential away from every page the tab opens from now on, the global a page looks for to tell whether the browser supports passkeys; it comes back after the test.
	 *
	 * @return void
	 */
	public function haveABrowserWithoutWebAuthn()
	{
		$answer = $this->devTools()->execute('Page.addScriptToEvaluateOnNewDocument', array('source' => 'delete window.PublicKeyCredential;'));
		$this->scriptIds[] = $answer['identifier'];
	}

	/**
	 * Put $html at the start of the body of every page the tab opens from now on, before the page's own scripts look for anything; it goes after the test.
	 *
	 * @param string $html
	 * @return void
	 */
	public function haveEveryPageStartWith($html)
	{
		$source = 'document.addEventListener("DOMContentLoaded", function () { document.body.insertAdjacentHTML("afterbegin", '.json_encode((string) $html).'); });';
		$answer = $this->devTools()->execute('Page.addScriptToEvaluateOnNewDocument', array('source' => $source));
		$this->scriptIds[] = $answer['identifier'];
	}

	/**
	 * @return void
	 */
	private function removeEveryVirtualAuthenticator()
	{
		foreach ($this->authenticatorIds as $authenticatorId)
		{
			$this->quietly('WebAuthn.removeVirtualAuthenticator', array('authenticatorId' => $authenticatorId));
		}
		$this->authenticatorIds = array();

		if ($this->environmentEnabled)
		{
			$this->quietly('WebAuthn.disable', array());
			$this->environmentEnabled = false;
		}
	}

	/**
	 * Send a clean-up command whose failure must not hide the test's own result.
	 *
	 * @param string $command
	 * @param array  $parameters
	 * @return void
	 */
	private function quietly($command, array $parameters)
	{
		try
		{
			$this->devTools()->execute($command, $parameters);
		}
		catch (\Exception $e)
		{
			$this->debugSection('VirtualAuthenticator', $command.' failed: '.$e->getMessage());
		}
	}

	/**
	 * @param string|null $authenticatorId
	 * @return string
	 */
	private function authenticatorId($authenticatorId)
	{
		if ($authenticatorId !== null)
		{
			return $authenticatorId;
		}

		if (!$this->authenticatorIds)
		{
			$this->fail('No virtual authenticator: call haveVirtualAuthenticator() first');
		}

		return end($this->authenticatorIds);
	}

	/**
	 * @return ChromeDevToolsDriver
	 */
	private function devTools()
	{
		return new ChromeDevToolsDriver($this->getModule('WebDriver')->webDriver);
	}
}

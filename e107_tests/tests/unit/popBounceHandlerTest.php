<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Mail Bounce Check must not open, count or close a mailbox that was never configured or never connected.
 */
class popBounceHandlerTest extends \Codeception\Test\Unit
{
	use \Test\CorePrefs;

	/** @var callable|null */
	private $restoreBouncePrefs;

	protected function _before()
	{
		require_once(e_HANDLER.'pop_bounce_handler.php');
		require_once(__DIR__.'/popBounceHandlerProbe.php');

		$this->restoreBouncePrefs = $this->withCorePrefs(array(
			'mail_bounce_email'  => 'bounce@example.com',
			'mail_bounce_delete' => 0,
		));
	}

	protected function _after()
	{
		if ($this->restoreBouncePrefs)
		{
			call_user_func($this->restoreBouncePrefs);
		}
	}

	/**
	 * The cron constructs the handler with no arguments, from prefs that were never saved.
	 */
	public function testTheCronLeavesAnUnconfiguredMailboxAlone()
	{
		$restore = $this->withCorePrefs(array(
			'mail_bounce_user'   => null,
			'mail_bounce_pass'   => null,
			'mail_bounce_email'  => null,
			'mail_bounce_pop3'   => null,
			'mail_bounce_type'   => null,
			'mail_bounce_port'   => null,
			'mail_bounce_delete' => null,
		));

		try
		{
			$printed = '';
			$reported = null;
			$handler = null;
			$raised = $this->raisedBy(function () use (&$handler, &$printed, &$reported)
			{
				$handler = new pop3BounceHandler();
				ob_start();

				try
				{
					$this->assertSame(false, $handler->connect());
					$this->assertSame(0, $handler->getTotalMails());
					$handler->close_mailbox();
					$reported = $handler->processBounces();
				}
				finally
				{
					$printed = ob_get_clean();
				}
			});
			$probe = new pop3BounceHandlerOpenProbe();
			$probeReport = $probe->processBounces();

			$this->assertSame(array(), $raised);
			$this->assertSame('', $printed);
			$this->assertSame(null, $reported);
			$this->assertSame(null, $probeReport);
			$this->assertSame('{:110/pop3}INBOX', $probe->mailbox());
			$this->assertSame(0, $probe->opened);
			$this->assertSame(0, $probe->counted);
			$this->assertSame(0, $probe->closed);
		}
		finally
		{
			$restore();
		}
	}

	/**
	 * Saved empty strings are the admin form with the fields left blank, which is a different read from a missing pref.
	 */
	public function testSavedBlankBouncePrefsAreNotOpened()
	{
		$restore = $this->withCorePrefs(array(
			'mail_bounce_user'   => '',
			'mail_bounce_pass'   => '',
			'mail_bounce_email'  => '',
			'mail_bounce_pop3'   => '',
			'mail_bounce_type'   => 'pop3',
			'mail_bounce_delete' => '',
		));

		try
		{
			$probe = new pop3BounceHandlerOpenProbe();
			$reported = null;
			$raised = $this->raisedBy(function () use ($probe, &$reported)
			{
				$this->assertSame(false, $probe->connect());
				$this->assertSame(0, $probe->rawTotal());
				$probe->rawClose();
				$reported = $probe->processBounces();
			});

			$this->assertSame(array(), $raised);
			$this->assertSame(null, $reported);
			$this->assertSame('{:110/pop3}INBOX', $probe->mailbox());
			$this->assertSame(0, $probe->opened);
			$this->assertSame(0, $probe->counted);
			$this->assertSame(0, $probe->closed);
			$this->assertSame(false, $probe->willDelete());
		}
		finally
		{
			$restore();
		}
	}

	/**
	 * @dataProvider blankMailboxes
	 * @param array $override
	 * @param string $mailbox
	 */
	public function testABlankHostStaysQuiet($override, $mailbox)
	{
		$probe = new pop3BounceHandlerOpenProbe($override);
		$printed = '';
		$reported = null;
		$raised = $this->raisedBy(function () use ($probe, &$printed, &$reported)
		{
			ob_start();

			try
			{
				$this->assertSame(false, $probe->connect());
				$this->assertSame(0, $probe->rawTotal());
				$probe->rawClose();
				$reported = $probe->processBounces();
			}
			finally
			{
				$printed = ob_get_clean();
			}
		});

		$this->assertSame(array(), $raised);
		$this->assertSame('', $printed);
		$this->assertSame(null, $reported);
		$this->assertSame($mailbox, $probe->mailbox());
		$this->assertSame(0, $probe->opened);
		$this->assertSame(0, $probe->counted);
		$this->assertSame(0, $probe->closed);
	}

	/**
	 * @return array
	 */
	public function blankMailboxes()
	{
		return array(
			'no host'            => array(self::bounceOverride(array(
				'mail_bounce_pop3' => '',
			)), '{:110/pop3}INBOX'),
			'blank host'         => array(self::bounceOverride(array(
				'mail_bounce_pop3' => '   ',
			)), '{:110/pop3}INBOX'),
			'nothing set'        => array(self::bounceOverride(array(
				'mail_bounce_user' => '',
				'mail_bounce_pass' => '',
				'mail_bounce_pop3' => '',
			)), '{:110/pop3}INBOX'),
			'missing keys'       => array(array(
				'mail_bounce_email'  => 'bounce@example.com',
				'mail_bounce_delete' => 0,
			), '{:110/pop3}INBOX'),
			'imap no host'       => array(self::bounceOverride(array(
				'mail_bounce_pop3' => '',
				'mail_bounce_type' => 'imap',
			)), '{:143}INBOX'),
			'pop3/notls no host' => array(self::bounceOverride(array(
				'mail_bounce_pop3' => '',
				'mail_bounce_type' => 'pop3/notls',
			)), '{:110/pop3/notls}INBOX'),
		);
	}

	/**
	 * A host with a blank login is half-configured: the open is attempted, and the failure is reported.
	 *
	 * @dataProvider halfConfiguredMailboxes
	 * @param array $override
	 * @param string $mailbox
	 */
	public function testAHostWithABlankLoginIsReported($override, $mailbox)
	{
		$probe = new pop3BounceHandlerOpenProbe($override);
		$reported = $probe->processBounces();

		$this->assertSame($mailbox, $probe->mailbox());
		$this->assertSame(1, $probe->opened);
		$this->assertSame(0, $probe->counted);
		$this->assertSame(0, $probe->closed);
		$this->assertOpenFailure($reported, $mailbox);
	}

	/**
	 * @return array
	 */
	public function halfConfiguredMailboxes()
	{
		return array(
			'no user'          => array(self::bounceOverride(array(
				'mail_bounce_user' => '',
			)), '{mail.example.com:110/pop3}INBOX'),
			'no password'      => array(self::bounceOverride(array(
				'mail_bounce_pass' => '',
			)), '{mail.example.com:110/pop3}INBOX'),
			'blank user'       => array(self::bounceOverride(array(
				'mail_bounce_user' => '   ',
			)), '{mail.example.com:110/pop3}INBOX'),
			'pop3/tls no user' => array(self::bounceOverride(array(
				'mail_bounce_user' => '',
				'mail_bounce_type' => 'pop3/tls',
				'mail_bounce_port' => '995',
			)), '{mail.example.com:995/pop3/tls}INBOX'),
		);
	}

	/**
	 * Rewriting the mailbox string must keep the scheme and port the handler has always built.
	 */
	public function testTheConnectionStringKeepsTheSchemeAndPort()
	{
		$pop3 = new pop3BounceHandlerOpenProbe($this->configured());
		$imap = new pop3BounceHandlerOpenProbe($this->configured(array('mail_bounce_type' => 'imap')));
		$tls = new pop3BounceHandlerOpenProbe($this->configured(array(
			'mail_bounce_type' => 'pop3/tls',
			'mail_bounce_port' => '995',
		)));
		$notls = new pop3BounceHandlerOpenProbe($this->configured(array('mail_bounce_type' => 'pop3/notls')));
		$imapPort = new pop3BounceHandlerOpenProbe($this->configured(array(
			'mail_bounce_type' => 'imap',
			'mail_bounce_port' => '993',
		)));

		$this->assertSame('{mail.example.com:110/pop3}INBOX', $pop3->mailbox());
		$this->assertSame('{mail.example.com:143}INBOX', $imap->mailbox());
		$this->assertSame('{mail.example.com:995/pop3/tls}INBOX', $tls->mailbox());
		$this->assertSame('{mail.example.com:110/pop3/notls}INBOX', $notls->mailbox());
		$this->assertSame('{mail.example.com:993}INBOX', $imapPort->mailbox());
		$this->assertSame(0, $pop3->opened);
	}

	/**
	 * @dataProvider awkwardButConfiguredMailboxes
	 * @param array $extra
	 * @param string $mailbox
	 */
	public function testASetPasswordOrHostStillOpens($extra, $mailbox)
	{
		$probe = new pop3BounceHandlerOpenProbe(array_merge($this->configured(), $extra));

		$this->assertSame(false, $probe->connect());
		$this->assertSame($mailbox, $probe->mailbox());
		$this->assertSame(1, $probe->opened);
	}

	/**
	 * Values that are blank to empty() or that start with "{:" once interpolated, but are a real login or host.
	 *
	 * @return array
	 */
	public function awkwardButConfiguredMailboxes()
	{
		return array(
			'password zero'    => array(array('mail_bounce_pass' => '0'), '{mail.example.com:110/pop3}INBOX'),
			'password spaces'  => array(array('mail_bounce_pass' => '   '), '{mail.example.com:110/pop3}INBOX'),
			'user zero'        => array(array('mail_bounce_user' => '0'), '{mail.example.com:110/pop3}INBOX'),
			'ipv6 host'        => array(array('mail_bounce_pop3' => '::1'), '{::1:110/pop3}INBOX'),
			'padded host'      => array(array('mail_bounce_pop3' => '  mail.example.com  '), '{mail.example.com:110/pop3}INBOX'),
		);
	}

	/**
	 * connect() failed, so the cron must not go on to count or close that handle.
	 */
	public function testAFailedOpenStopsBeforeCountingOrClosing()
	{
		$probe = new pop3BounceHandlerOpenProbe($this->configured());
		$printed = '';
		$reported = null;
		$raised = $this->raisedBy(function () use ($probe, &$printed, &$reported)
		{
			ob_start();

			try
			{
				$this->assertSame(false, $probe->connect());
				$reported = $probe->processBounces();
			}
			finally
			{
				$printed = ob_get_clean();
			}
		});

		$this->assertSame(array(), $raised);
		$this->assertSame('', $printed);
		$this->assertSame(2, $probe->opened);
		$this->assertSame(0, $probe->counted);
		$this->assertSame(0, $probe->closed);
		$this->assertSame(0, $probe->rawTotal());
		$probe->rawClose();
		$this->assertOpenFailure($reported, '{mail.example.com:110/pop3}INBOX');
	}

	/**
	 * imap_headers() returns false when the mailbox cannot be read. count() of that is a TypeError on PHP 8 and a warning on PHP 7.4.
	 */
	public function testAFalseHeaderListCountsAsNoMail()
	{
		$this->assertSame(0, (new pop3BounceHandlerHeaderProbe(false))->getTotalMails());
		$this->assertSame(0, (new pop3BounceHandlerHeaderProbe(array()))->getTotalMails());
		$this->assertSame(3, (new pop3BounceHandlerHeaderProbe(array('a', 'b', 'c')))->getTotalMails());
	}

	/**
	 * On PHP 8.1 imap_open() returns an IMAP\Connection object, which is a connection even though it is not a resource.
	 */
	public function testAnObjectHandleCountsAsConnected()
	{
		$probe = new pop3BounceHandlerOpenProbe($this->configured());
		$probe->openResult = new stdClass();

		$this->assertSame(true, $probe->connect());
		$this->assertSame(1, $probe->opened);
	}

	/**
	 * PHP 8.4 does not ship ext-imap. A configured mailbox must not fatal looking for imap_open().
	 */
	public function testAMissingImapExtensionDoesNotOpen()
	{
		if (function_exists('imap_open'))
		{
			$this->markTestSkipped('The IMAP extension is loaded, so this only runs where imap_open() is absent.');
		}

		$handler = new pop3BounceHandler($this->configured());
		$printed = '';
		$reported = null;
		$raised = $this->raisedBy(function () use ($handler, &$printed, &$reported)
		{
			ob_start();

			try
			{
				$this->assertSame(false, $handler->connect());
				$this->assertSame(0, $handler->getTotalMails());
				$handler->close_mailbox();
				$reported = $handler->processBounces();
			}
			finally
			{
				$printed = ob_get_clean();
			}
		});

		$this->assertSame(array(), $raised);
		$this->assertSame('', $printed);
		$this->assertSame(
			'Could not open bounce mailbox {mail.example.com:110/pop3}INBOX: the PHP IMAP extension is not loaded',
			$reported
		);
	}

	/**
	 * A refused connection reports imap_last_error() on one line, naming the mailbox.
	 */
	public function testAFailedOpenReportsImapLastError()
	{
		$probe = new pop3BounceHandlerLastErrorProbe($this->configured());
		$reported = $probe->processBounces();

		$this->assertSame(1, $probe->opened);
		$this->assertSame(0, $probe->counted);
		$this->assertSame(0, $probe->closed);
		$this->assertSame(
			'Could not open bounce mailbox {mail.example.com:110/pop3}INBOX: Authentication failed',
			$reported
		);
		$this->assertFalse(strpos($reported, "\n"));
	}

	/**
	 * A subclass that overrides connect() and does not return a value still has its handle processed.
	 */
	public function testAVoidConnectThatSetsAHandleStillProcesses()
	{
		$handler = new pop3BounceHandlerVoidConnect($this->configured());
		$reported = $handler->processBounces();

		$this->assertSame(null, $reported);
		$this->assertSame(1, $handler->counted);
		$this->assertSame(1, $handler->closed);
	}

	/**
	 * Schedule Tasks shows the printed line to the administrator, and anybody can send a bounce.
	 */
	public function testTheIdentifierOfABounceIsPrintedAsText()
	{
		$handler = new pop3BounceHandlerMailProbe($this->configured());
		$handler->body = "Undelivered\r\nX-e107-id:<i title=\"a\">1</i>\xE9\r\n";
		ob_start();

		try
		{
			$handler->processBounces();
		}
		finally
		{
			$printed = ob_get_clean();
		}

		$this->assertSame("Email: <br />Header: &lt;i title=&quot;a&quot;&gt;1&lt;/i&gt;\xEF\xBF\xBD<br />", $printed);
		$this->assertSame(array("<i title=\"a\">1</i>\xE9"), $handler->marked);
	}

	/**
	 * The cron task returns the failure string so the runner can log it and mail the task report.
	 */
	public function testTheCronReturnsTheBounceFailure()
	{
		if (function_exists('imap_open'))
		{
			$this->markTestSkipped('The IMAP extension is loaded, so this only runs where imap_open() is absent.');
		}

		if (!defined('e107_INIT'))
		{
			define('e107_INIT', true);
		}

		require_once(e_HANDLER.'cron_class.php');

		$restore = $this->withCorePrefs(array(
			'mail_bounce_user'   => 'bounce',
			'mail_bounce_pass'   => 'secret',
			'mail_bounce_email'  => 'bounce@example.com',
			'mail_bounce_pop3'   => 'mail.example.com',
			'mail_bounce_type'   => 'pop3',
			'mail_bounce_delete' => 0,
		));

		try
		{
			$result = (new _system_cron())->procEmailBounce();
		}
		finally
		{
			$restore();
		}

		$this->assertSame(
			'Could not open bounce mailbox {mail.example.com:110/pop3}INBOX: the PHP IMAP extension is not loaded',
			$result
		);
	}

	/**
	 * Deleting after a read still follows the pref, including when that pref was never saved.
	 */
	public function testDeleteStillFollowsThePref()
	{
		$restoreOn = $this->withCorePrefs(array('mail_bounce_delete' => 1));

		try
		{
			$this->assertSame(true, (new pop3BounceHandlerOpenProbe($this->configured()))->willDelete());
		}
		finally
		{
			$restoreOn();
		}

		$restoreOff = $this->withCorePrefs(array('mail_bounce_delete' => null));

		try
		{
			$raised = $this->raisedBy(function ()
			{
				$this->assertSame(false, (new pop3BounceHandlerOpenProbe($this->configured()))->willDelete());
			});
			$this->assertSame(array(), $raised);
		}
		finally
		{
			$restoreOff();
		}
	}

	/**
	 * @param array $extra
	 * @return array
	 */
	/**
	 * @param mixed $reported
	 * @param string $mailbox
	 */
	private function assertOpenFailure($reported, $mailbox)
	{
		$this->assertTrue(is_string($reported));
		$this->assertSame(0, strpos($reported, 'Could not open bounce mailbox '.$mailbox.': '));
		$this->assertFalse(strpos($reported, "\n"));
	}

	private function configured($extra = array())
	{
		return self::bounceOverride($extra);
	}

	/**
	 * @param array $extra
	 * @return array
	 */
	private static function bounceOverride($extra = array())
	{
		return array_merge(array(
			'mail_bounce_user'   => 'bounce',
			'mail_bounce_pass'   => 'secret',
			'mail_bounce_email'  => 'bounce@example.com',
			'mail_bounce_pop3'   => 'mail.example.com',
			'mail_bounce_type'   => 'pop3',
			'mail_bounce_delete' => 0,
		), $extra);
	}

	/**
	 * Diagnostics the bounce check itself raises. E_DEPRECATED is included: PHP 8.1 deprecates writing into a FALSE $override.
	 *
	 * @param callable $callback
	 * @return array
	 */
	private function raisedBy($callback)
	{
		$raised = array();
		$reporting = error_reporting(E_ALL);
		set_error_handler(function ($severity, $message) use (&$raised)
		{
			$raised[] = $message;

			return true;
		});

		try
		{
			call_user_func($callback);
		}
		catch (\Exception $e)
		{
			$raised[] = $e->getMessage();
		}
		catch (\Throwable $e)
		{
			$raised[] = $e->getMessage();
		}
		finally
		{
			restore_error_handler();
			error_reporting($reporting);
		}

		return $raised;
	}
}

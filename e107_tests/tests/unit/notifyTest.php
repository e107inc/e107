<?php


class notifyTest extends \Test\Unit
{

	/** @var notify */
	protected $nt;

	protected function _before()
	{
		e107::getPlugin()->install('_blank');

		try
		{
			$this->nt = $this->make('notify');
		}

		catch(Exception $e)
		{
			$this->fail($e->getMessage());
		}

		$this->nt->__construct();

	}

	function _after()
	{
		e107::getPlugin()->uninstall('_blank', array('delete_xfields' => true));
	}

	public function testSendCustom()
	{
		// Simulate saved pref
		$this->nt->notify_prefs['event'] = array (
			'custom_event' =>  array (
				    'class' => '_blank::other_type', // _blank plugin e_notify.php router()
				    'recipient' => 'exampleAccount',
				    'include' => '',
				    'legacy' => '0',
				  ),
		);

		$expected = array (
		  'id'          => 'custom_event',
		  'subject'     => 'Test subject',
		  'message'     => 'Test message',
		  'recipient'   => 'exampleAccount',
		);

		$result = $this->nt->send('custom_event','Test subject','Test message');
		$this->assertSame($expected, $result);

	}

	public function testANoticeIsReadBeforeItsConstantsAreFilledIn()
	{
		$this->nt->notify_prefs['event'] = array('custom_event' => array('class' => '_blank::other_type', 'recipient' => 'exampleAccount', 'include' => '', 'legacy' => '0'));

		$result = $this->nt->send('custom_event', 'Test subject', '<p>{e_IMAGE}</p><!--{e_CORE}><i>a</i>-->');
		$this->assertSame('<p>'.SITEURLBASE.e_IMAGE_ABS.'</p><!--&#123;e_CORE}&#62;&lt;i&#62;a&lt;/i&#62;-->', $result['message']);

		$outlook = '<!--[if mso]><p>a</p><![endif]-->';
		$result = $this->nt->send('custom_event', 'Test subject', $outlook);
		$this->assertSame($outlook, $result['message']);
	}

	public function testASignupNoticePrintsWhatWasPostedAsText()
	{
		$sent = null;
		$notify = $this->make('notify', array('sendForAuthor' => function ($author, $event, $subject, $message) use (&$sent)
		{
			$sent = $message;
		}));

		$notify->notify_usersup(array(
			'loginname'   => 'newcomer',
			'<i>name</i>' => '<a href="https://example.com/">Sign in</a>',
			'realname'    => "Jos\xE9",
			'ue'          => array('user_<b>town</b>' => "O'Hare & <img src=x>"),
		));

		$this->assertSame('loginname: newcomer<br />'
			.'&lt;i&gt;name&lt;/i&gt;: &lt;a href=&quot;https://example.com/&quot;&gt;Sign in&lt;/a&gt;<br />'
			."realname: Jos\xEF\xBF\xBD<br />"
			.'&lt;b&gt;town&lt;/b&gt;: O&#039;Hare &amp; &lt;img src=x&gt;<br />', $sent);
	}

	public function testALoginNoticePrintsTheMembersAddressAsText()
	{
		$sent = array();
		$notify = $this->make('notify', array('sendForAuthor' => function ($author, $event, $subject, $message) use (&$sent)
		{
			$sent[] = $message;
		}));

		$notify->notify_login(array('user_id' => 7, 'user_email' => '"<i>o\'neill</i>"@example.com'));
		$notify->notify_login(array('user_id' => 7, 'user_email' => 'o&#039;neill@example.com'));

		$this->assertStringStartsWith('user_id: 7<br />user_email: &quot;&lt;i&gt;o&#039;neill&lt;/i&gt;&quot;@example.com<br />', $sent[0]);
		$this->assertStringStartsWith('user_id: 7<br />user_email: o&#039;neill@example.com<br />', $sent[1]);
	}

	/**
	 * @return array one stored plugin entry each: its event id, its include, its legacy flag, the folders in e_notify_list and in plug_installed, and the callback it registers, or null
	 */
	public function storedPluginEntries()
	{
		$none = array();
		$blank = array('_blank');
		$callback = array('_blank_notify', 'example_event');

		return array(
			'a listed folder'                                    => array('example_event', '_blank', '0', $blank, $none, $callback),
			'a listed legacy folder'                             => array('example_event', 'example-legacy', '1', array('example-legacy'), $none, 'notify_example_event'),
			'an installed folder missing from the list'          => array('example_event', '_blank', '0', $none, $blank, $callback),
			'an installed legacy folder missing from the list'   => array('example_event', '_blank', '1', $none, $blank, 'notify_example_event'),
			'an installed folder without an e_notify.php'        => array('example_event', 'example-installed', '0', $none, array('example-installed'), null),
			'an installed legacy folder without an e_notify.php' => array('example_event', 'example-installed', '1', $none, array('example-installed'), null),
			'a folder neither listed nor installed'              => array('example_event', '_blank', '0', $none, $none, null),
			'a legacy folder neither listed nor installed'       => array('example_event', '_blank', '1', $none, $none, null),
			'a path that leads back into a listed folder'        => array('example_event', '_blank/../_blank', '0', $blank, $blank, null),
			'a legacy path that leads back into a listed folder' => array('example_event', '_blank/../_blank', '1', $blank, $blank, null),
			'a folder that is not a string'                      => array('example_event', $blank, '0', $blank, $blank, null),
			'an id that names a static method'                   => array('e107::getPref', '_blank', '0', $blank, $blank, null),
			'a legacy id that is not a plain word'               => array('example-event', 'example-legacy', '1', array('example-legacy'), $none, null),
		);
	}

	/**
	 * A stored plugin entry registers only under a plain-word id, for a plugin in e_notify_list or an installed plugin with an e_notify.php.
	 * @dataProvider storedPluginEntries
	 * @param string $id
	 * @param string|array $include
	 * @param string $legacy
	 * @param string[] $listed
	 * @param string[] $installed
	 * @param array|string|null $callback
	 */
	public function testRegisterEventsAcceptsOnlyPlainIdsFromNotifyingPlugins($id, $include, $legacy, $listed, $installed, $callback)
	{
		$event = e107::getEvent();

		$this->nt->notify_prefs['event'] = array(
			$id => array('class' => '254', 'include' => $include, 'legacy' => $legacy),
		);

		$restore = $this->withCorePrefs(array(
			'e_notify_list'  => array_combine($listed, $listed),
			'plug_installed' => array_fill_keys($installed, '1.0'),
		));

		try
		{
			$this->nt->registerEvents();

			if($callback === null)
			{
				$this->assertArrayNotHasKey($id, $event->functions);
			}
			else
			{
				$this->assertArrayHasKey($id, $event->functions);
				$this->assertContains($callback, $event->functions[$id]);
			}
		}
		finally
		{
			$restore();
			unset($event->functions[$id], $event->includes[$id]);
		}
	}

	/**
	 * Each line of the user verification notice puts a value after its label, and the labels used to carry the space themselves.
	 *
	 * @see https://github.com/e107inc/e107/issues/6331
	 */
	public function testUserVerificationLinesAreSpacedFromTheirValues()
	{
		e107::coreLan('notify');

		$sent = array();
		$nt = $this->make('notify', array('sendForAuthor' => function($author, $id, $subject, $message) use (&$sent) {
			$sent[] = $message;
		}));

		$nt->notify_userveri(array('user_id' => 42, 'user_loginname' => 'exampleAccount'));

		$this->assertCount(1, $sent, 'The verification notice must have been sent once');

		$this->assertStringContainsString(NT_LAN_UV_2.' 42', $sent[0], $sent[0]);
		$this->assertStringContainsString(NT_LAN_UV_3.' exampleAccount', $sent[0], $sent[0]);
		$this->assertStringContainsString(NT_LAN_UV_4.' '.e107::getIPHandler()->getIP(FALSE), $sent[0], $sent[0]);
		$this->assertStringNotContainsString(NT_LAN_UV_2.'42', $sent[0], $sent[0]);
	}


}

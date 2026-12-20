<?php


class notifyTest extends \Codeception\Test\Unit
{
	use \Test\CorePrefs;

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

	/**
	 * @return array one stored plugin entry each: its include, its legacy flag, the folders in e_notify_list and in plug_installed, and the callback it registers, or null
	 */
	public function storedPluginEntries()
	{
		$none = array();
		$blank = array('_blank');
		$callback = array('_blank_notify', 'example_event');

		return array(
			'a listed folder'                                    => array('_blank', '0', $blank, $none, $callback),
			'a listed legacy folder'                             => array('example-legacy', '1', array('example-legacy'), $none, 'notify_example_event'),
			'an installed folder missing from the list'          => array('_blank', '0', $none, $blank, $callback),
			'an installed legacy folder missing from the list'   => array('_blank', '1', $none, $blank, 'notify_example_event'),
			'an installed folder without an e_notify.php'        => array('example-installed', '0', $none, array('example-installed'), null),
			'an installed legacy folder without an e_notify.php' => array('example-installed', '1', $none, array('example-installed'), null),
			'a folder neither listed nor installed'              => array('_blank', '0', $none, $none, null),
			'a legacy folder neither listed nor installed'       => array('_blank', '1', $none, $none, null),
			'a path that leads back into a listed folder'        => array('_blank/../_blank', '0', $blank, $blank, null),
			'a legacy path that leads back into a listed folder' => array('_blank/../_blank', '1', $blank, $blank, null),
			'a folder that is not a string'                      => array($blank, '0', $blank, $blank, null),
		);
	}

	/**
	 * A stored plugin entry registers only for a plugin in e_notify_list or an installed plugin with an e_notify.php.
	 * @dataProvider storedPluginEntries
	 * @param string|array $include
	 * @param string $legacy
	 * @param string[] $listed
	 * @param string[] $installed
	 * @param array|string|null $callback
	 */
	public function testRegisterEventsAcceptsOnlyNotifyingPluginFolders($include, $legacy, $listed, $installed, $callback)
	{
		$event = e107::getEvent();

		$this->nt->notify_prefs['event'] = array(
			'example_event' => array('class' => '254', 'include' => $include, 'legacy' => $legacy),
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
				$this->assertArrayNotHasKey('example_event', $event->functions);
			}
			else
			{
				$this->assertArrayHasKey('example_event', $event->functions);
				$this->assertContains($callback, $event->functions['example_event']);
			}
		}
		finally
		{
			$restore();
			unset($event->functions['example_event'], $event->includes['example_event']);
		}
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


}

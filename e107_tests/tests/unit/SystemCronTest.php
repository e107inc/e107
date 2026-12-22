<?php

/**
 * What the Test Email is allowed to say about the site it is describing, and what it leaves behind when it cannot be sent; and what the core update mail takes from the release feed.
 *
 * @see _system_cron::withoutSecrets()
 */
class SystemCronTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;

	const TOKEN = 'd8f1a0b3c5e7290146a8b2d4f60c9e13a7b5d029';

	const MAILER = 'core/e107/singleton/e107Email';

	const XML = 'core/e107/singleton/xmlClass';

	/** @var _system_cron */
	private $cron;

	/** @var \e107\Reflection\ReflectionMethod */
	private $withoutSecrets;

	/** @var mixed */
	private $savedPwd;

	/** @var mixed the mailer as found, restored in _after() */
	private $mailer;

	/** @var mixed the XML parser as found, restored in _after() */
	private $xml;

	protected function _before()
	{
		require_once(e_HANDLER . 'cron_class.php');

		$this->mailer = e107::getRegistry(self::MAILER);
		$this->xml = e107::getRegistry(self::XML);
		$this->savedPwd = e107::getConfig()->get('e_cron_pwd');
		e107::getConfig()->set('e_cron_pwd', self::TOKEN);

		$this->cron = new _system_cron();
		$this->withoutSecrets = new \e107\Reflection\ReflectionMethod('_system_cron', 'withoutSecrets');
	}

	protected function _after()
	{
		e107::setRegistry(self::MAILER, $this->mailer);
		e107::setRegistry(self::XML, $this->xml);
		e107::getConfig()->set('e_cron_pwd', $this->savedPwd);
	}

	/**
	 * @param array $vars
	 * @return array
	 */
	private function filter(array $vars)
	{
		return $this->withoutSecrets->invoke($this->cron, $vars);
	}

	public function testTokenIsRedactedWhereverItAppears()
	{
		$result = $this->filter(array(
			'e_QUERY'       => 'token=' . self::TOKEN,
			'e_TBQS'        => 'token=' . self::TOKEN,
			'e_REQUEST_URL' => 'https://example.com/cron.php?token=' . self::TOKEN,
			'MYSQL_DATABASE' => 'e107',
		));

		self::assertFalse(strpos(json_encode($result), self::TOKEN),
			'The cron token survived somewhere in the dump.');

		self::assertSame('token=' . _system_cron::REDACTED, $result['e_QUERY']);
		self::assertSame('token=' . _system_cron::REDACTED, $result['e_TBQS']);
		self::assertSame('https://example.com/cron.php?token=' . _system_cron::REDACTED,
			$result['e_REQUEST_URL']);
	}

	public function testTokenIsRedactedInsideNestedArrays()
	{
		$result = $this->filter(array(
			'e_SOMETHING' => array('deep' => array('deeper' => 'token=' . self::TOKEN)),
		));

		self::assertSame('token=' . _system_cron::REDACTED,
			$result['e_SOMETHING']['deep']['deeper']);
	}

	/**
	 * @return array
	 */
	public function secretKeyProvider()
	{
		return array(
			'e107 request line'  => array('e_REQUEST_URI'),
			'server request line' => array('REQUEST_URI'),
			'server query string' => array('QUERY_STRING'),
			'command line'       => array('argv'),
			'HTTP credentials'   => array('HTTP_AUTHORIZATION'),
			'CSRF token'         => array('HTTP_X_CSRF_TOKEN'),
			'database password'  => array('MYSQL_PASSWORD'),
			'root password'      => array('MYSQL_ROOT_PASSWORD'),
			'API secret'         => array('AWS_SECRET_ACCESS_KEY'),
		);
	}

	/**
	 * @dataProvider secretKeyProvider
	 * @param string $key
	 */
	public function testKeysThatNameASecretAreDropped($key)
	{
		$result = $this->filter(array($key => 'whatever', 'e_HTTP' => '/'));

		self::assertArrayNotHasKey($key, $result);
		self::assertArrayHasKey('e_HTTP', $result);
	}

	public function testValuesThatAreNotSecretAreUntouched()
	{
		$vars = array(
			'e_HTTP'    => '/',
			'e_BASE'    => '/var/www/html/',
			'SERVER_PORT' => 443,
			'e_MENU'    => null,
			'PATH'      => '/usr/local/bin:/usr/bin:/bin',
		);

		self::assertSame($vars, $this->filter($vars));
	}

	public function testNoTokenConfiguredLeavesEveryValueIntact()
	{
		e107::getConfig()->set('e_cron_pwd', '');

		$vars = array('e_QUERY' => 'token=', 'e_HTTP' => '/', 'e_BASE' => '/var/www/html/');

		self::assertSame($vars, $this->filter($vars));
	}

	/**
	 * e107Email::sendEmail() answers a failed send with the mailer's error message, never with false.
	 */
	public function testATestEmailThatCouldNotBeSentIsWrittenToTheErrorLog()
	{
		$log = tempnam(sys_get_temp_dir(), 'e107cron');
		$previousLog = ini_set('error_log', $log);
		e107::setRegistry(self::MAILER, $this->make('e107Email', array('sendEmail' => 'Could not execute: /bin/false')));

		try
		{
			$this->cron->sendEmail();
			$logged = file_get_contents($log);
		}
		finally
		{
			ini_set('error_log', $previousLog);
			unlink($log);
		}

		self::assertStringContainsString('_system_cron::sendEmail() failed to send email', $logged,
			'A Test Email that could not be sent must say so in the error log.');
	}

	/**
	 * From PHP 8.5, error_get_last() after a fatal error also holds the stack trace, with every frame's arguments.
	 */
	public function testTheLastErrorIsMailedWithoutItsTrace()
	{
		$probe = "\$mailer = ".var_export(self::MAILER, true).";\n".<<<'PHP'
class CapturedTestEmail
{
	public function sendEmail($to, $name, $eml)
	{
		echo "\nTEST-EMAIL:".json_encode($eml['body'])."\n";

		return true;
	}
}

e107::setRegistry($mailer, new CapturedTestEmail());
require_once(e_HANDLER.'cron_class.php');
register_shutdown_function(function () { $cron = new _system_cron(); $cron->sendEmail(); });
set_error_handler(null);
error_reporting(E_ALL & ~E_DEPRECATED);
trigger_error('the job failed', E_USER_ERROR);
PHP;

		list($output) = $this->runInBootedCli($probe, '', array('cli' => true, 'debug' => false));
		$body = self::reportedAfter($output, 'TEST-EMAIL:', 'the child whose job failed');

		self::assertStringContainsString('the job failed', $body, 'the Test Email still names the last error');
		self::assertStringNotContainsString('[trace]', $body, 'the last error is mailed without its stack trace');
	}

	public function testTheCoreUpdateMailEncodesWhatTheReleaseFeedSent()
	{
		$feed = array('core' => array(array('@attributes' => array(
			'name'    => 'e107 v99.0.0',
			'url'     => 'https://e107.org/download?a="b\'c',
			'date'    => '2026-11-01',
			'version' => '99.0.0<b>',
			'infourl' => 'https://e107.org/notes?a=<i>',
		), 'description' => 'Newest')));
		$sent = array();
		e107::setRegistry(self::XML, $this->make('xmlClass', array('loadXMLfile' => $feed)));
		e107::setRegistry(self::MAILER, $this->make('e107Email', array('sendEmail' => function ($to, $name, $eml) use (&$sent)
		{
			$sent[] = $eml['body'];

			return true;
		})));

		$this->cron->checkCoreUpdate();

		self::assertCount(1, $sent, 'The core update mail was not sent, so the assertions below prove nothing.');
		self::assertStringContainsString("href='https://e107.org/download?a=&quot;b&#039;c'", $sent[0], 'The mail did not link the download address, or let it close its attribute.');
		self::assertStringContainsString('Download v99.0.0&lt;b&gt;', $sent[0], 'The mail wrote the version as markup.');
		self::assertStringContainsString('https://e107.org/notes?a=&lt;i&gt;', $sent[0], 'The mail wrote the release notes address as markup.');
	}
}

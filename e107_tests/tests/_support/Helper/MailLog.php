<?php

namespace Helper;

/** The mail e107 writes to its mail log instead of sending while mail_log_options is "1,1", cleared and read through a probe of its own. */
class MailLog extends AppFixture
{
	const PROBE_FILE = 'e107_tests_mail_log_probe.php';

	/**
	 * Empty the mail log.
	 *
	 * @return void
	 */
	public function clearMailLog()
	{
		$this->probe('clear');
	}

	/**
	 * @return string every mail logged since the log was last cleared, after the probe's PROBE_OK line
	 */
	public function grabMailLog()
	{
		return $this->probe('read');
	}

	/**
	 * @param \Codeception\TestInterface $test
	 */
	public function _after(\Codeception\TestInterface $test)
	{
		$this->deleteOwnProbe(self::PROBE_FILE);
	}

	/**
	 * @param string $act
	 * @return string probe output
	 */
	private function probe($act)
	{
		return $this->runOwnProbe(self::PROBE_FILE, $this->probeSource(), 'act='.$act);
	}

	/**
	 * @return string
	 */
	private function probeSource()
	{
		return <<<'PHP'
<?php
$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');

$logFile = e_LOG.'mailoutlog.log';

switch(isset($_GET['act']) ? $_GET['act'] : '')
{
	case 'clear':
		@unlink($logFile);
		echo "PROBE_OK\n";
		break;

	case 'read':
		clearstatcache();
		echo "PROBE_OK\n";
		echo is_readable($logFile) ? file_get_contents($logFile) : '';
		break;
}
PHP;
	}
}

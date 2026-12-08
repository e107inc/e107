<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

/**
 * How {@see \Sandbox\Outcome} judges a finished batch by the report it left behind.
 */
class sandboxOutcomeTest extends \Codeception\Test\Unit
{
	/** @var string */
	private $dir;

	protected function _before()
	{
		require_once codecept_root_dir().'lib/sandbox/autoload.php';

		$this->dir = sys_get_temp_dir().'/sandboxOutcomeTest-'.uniqid();
	}

	protected function _after()
	{
		@unlink($this->dir.'/report.xml');
		@rmdir($this->dir);
	}

	public function testABatchThatLeftNoReportDiedBeforeWritingIt()
	{
		$outcome = $this->outcomeOf(255, null);

		self::assertSame('the process died before writing its report', $outcome->crashed);
		self::assertFalse($outcome->passed());
	}

	public function testABatchThatLeftAnEmptyReportDiedBeforeWritingIt()
	{
		$outcome = $this->outcomeOf(255, '');

		self::assertSame('the process died before writing its report', $outcome->crashed);
		self::assertFalse($outcome->passed());
	}

	public function testABatchWhoseReportWillNotLoadSaysWhyAndFailsThoughItExitedCleanly()
	{
		$outcome = $this->outcomeOf(0, "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<testsuites>\n<testsuite name=\"unit\">\n"
			."<testcase name=\"works\" class=\"aTest\" file=\"/app/tests/unit/aTest.php\" assertions=\"1\" time=\"0.5\"><system-out>\x1b[32mok\x1b[0m</system-out></testcase>\n"
			."</testsuite>\n</testsuites>\n");

		self::assertSame('its report would not load (line 4): PCDATA invalid Char value 27', $outcome->crashed);
		self::assertFalse($outcome->passed());
	}

	public function testWhyAReportWillNotLoadIsGivenOnOneLine()
	{
		$outcome = $this->outcomeOf(0, "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<testsuites>\n<testsuite name=\"unit\">\n"
			."<testcase name=\"works\" class=\"aTest\" file=\"/app/tests/unit/aTest.php\" assertions=\"1\" time=\"0.5\"><system-out>caf\xe9</system-out></testcase>\n"
			."</testsuite>\n</testsuites>\n");

		self::assertStringStartsWith('its report would not load (line ', $outcome->crashed);
		self::assertSame(0, preg_match('/[\r\n]/', $outcome->crashed), $outcome->crashed);
	}

	public function testABatchWhoseReportLoadsIsCountedFromIt()
	{
		$outcome = $this->outcomeOf(0, '<?xml version="1.0" encoding="UTF-8"?><testsuites><testsuite name="unit">'
			.'<testcase name="works" class="aTest" file="/app/tests/unit/aTest.php" assertions="2" time="0.5"/>'
			.'</testsuite></testsuites>');

		self::assertNull($outcome->crashed);
		self::assertTrue($outcome->passed());
		self::assertSame(1, $outcome->counts['tests']);
		self::assertSame(2, $outcome->counts['assertions']);
		self::assertSame(array('tests/unit/aTest.php' => 0.5), $outcome->seconds);
	}

	/**
	 * @param int $exitCode what the batch's process exited with
	 * @param string|null $report what it left in report.xml, or null for no file
	 * @return \Sandbox\Outcome
	 */
	private function outcomeOf($exitCode, $report)
	{
		$batch = new \Sandbox\Batch(1, array('tests/unit/aTest.php'), 1, 'e107', $this->dir);
		$batch->exitCode = $exitCode;
		if ($report !== null)
		{
			file_put_contents($this->dir.'/report.xml', $report);
		}

		return new \Sandbox\Outcome($batch, '/app');
	}
}

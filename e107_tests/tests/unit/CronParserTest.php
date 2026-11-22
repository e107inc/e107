<?php


class CronParserTest extends \Codeception\Test\Unit
{

	/** @var CronParser */
	protected $cp;

	protected function _before()
	{
		require_once(e_HANDLER."cron_class.php");

		try
		{
			$this->cp = $this->make('CronParser');
		}

		catch(Exception $e)
		{
			$this->fail($e->getMessage());
		}

	}
	public function testCalcLastRan()
	{
		$lastTimeZone = date_default_timezone_get();
		date_default_timezone_set('America/Chihuahua');
	
		$this->cp->calcLastRan('* * * * *');
		
		$due = $this->cp->getLastDue();
		$now = $this->cp->getNow();

		list($date, $time) = explode('T', $due);
		list($year,$month,$day) = explode('-', $date);
		list($hour,$minute) = explode(':', $time);

		$this->assertSame($minute, $now[0]);
		$this->assertSame($hour, $now[1]);
		$this->assertSame($day, $now[2]);
		$this->assertSame($month, $now[3]);
		$this->assertSame($year, $now[5]);

		date_default_timezone_set($lastTimeZone);
	}

	public function testARangeStopsAtTheHighestValueAFieldTakes()
	{
		$this->assertSame(range(0, 59), array_map('intval', $this->cp->expand_ranges('0-200000')));
		$this->assertSame(array(), $this->cp->expand_ranges('100000-200000'));
	}

	public function testListsAndRangesExpandAsBefore()
	{
		$this->assertSame(array(1, 2, 3, 4, 5, 10, 20, 21, 22), array_map('intval', $this->cp->expand_ranges('1-5,10,20-22')));
		$this->assertSame(array(9, 10, 11, 12, 13, 14, 15, 16, 17), array_map('intval', $this->cp->expand_ranges('9-17')));
		$this->assertSame(array(30), array_map('intval', $this->cp->expand_ranges('30')));
	}

}

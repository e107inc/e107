<?php

use e107\Reflection\ReflectionMethod;

/**
 * Two requests that change the ban list at the same moment leave a ban file with the entries of both.
 */
class banlistFileLockTest extends \Test\Unit
{
	const ADDRESS = '10.77.99.14';

	/** @var resource|null */
	private $other = null;

	/** @var string a file the other request makes once it holds the lock */
	private $signal = '';

	protected function _before()
	{
		require_once(e_HANDLER.'iphandler_class.php');
		$this->signal = sys_get_temp_dir().'/banlist-lock-'.uniqid();
	}

	protected function _after()
	{
		if(is_resource($this->other))
		{
			proc_close($this->other);
		}

		if(is_file($this->signal))
		{
			unlink($this->signal);
		}

		e107::getDb()->delete('banlist', "banlist_ip = '".e107::getIPHandler()->ipEncode(self::ADDRESS)."'");
		e107::getIPHandler()->regenerateFiles();
	}

	public function testAnEntryMadeWhileAnotherRequestWritesIsInTheFile()
	{
		$this->otherRequestHoldsTheLock(1);

		self::assertTrue((new banlistManager())->writeBanListFiles('ip,htaccess'));

		self::assertTrue($this->addressIsInTheFile());
	}

	public function testTheFilesAreWrittenAllTheSameWhereTheLockStaysTaken()
	{
		$this->otherRequestHoldsTheLock(banlistManager::FILE_LOCK_WAIT + 2);
		$before = microtime(true);

		self::assertTrue((new banlistManager())->writeBanListFiles('ip,htaccess'));

		self::assertGreaterThan(banlistManager::FILE_LOCK_WAIT - 1, microtime(true) - $before);
		self::assertFalse($this->addressIsInTheFile());
	}

	public function testAPageThatFindsNoBanFileLeavesItToTheRequestThatIsWriting()
	{
		$dir = sys_get_temp_dir().'/'.uniqid('no-ban-file');
		mkdir($dir);
		$this->otherRequestHoldsTheLock(2);
		$before = microtime(true);

		try
		{
			(new eIPHandler($dir))->ban();
		}
		finally
		{
			rmdir($dir);
		}

		self::assertLessThan(1.5, microtime(true) - $before);
	}

	/**
	 * Starts another request that takes the lock, waits, bans {@see banlistFileLockTest::ADDRESS} and lets the lock go; returns once it has the lock.
	 *
	 * @param int $seconds
	 * @return void
	 */
	private function otherRequestHoldsTheLock($seconds)
	{
		$name = new ReflectionMethod('banlistManager', 'fileLockName');

		$php = $this->cliBoot(array('cli' => true))
			.'$sql = e107::getDb(); $sql->gen("SELECT GET_LOCK(\''.$name->invoke(new banlistManager()).'\', 9)"); '
			.'touch('.var_export($this->signal, true).'); sleep('.(int) $seconds.'); '
			.'$sql->gen("INSERT INTO #banlist (banlist_ip, banlist_bantype, banlist_datestamp, banlist_banexpires, banlist_admin, banlist_reason, banlist_notes) VALUES (\''.e107::getIPHandler()->ipEncode(self::ADDRESS).'\', -1, '.time().', 0, 0, \'\', \'\')");';

		$this->other = proc_open('exec '.escapeshellarg(PHP_BINARY).' -r '.escapeshellarg($php), array(1 => array('file', '/dev/null', 'w'), 2 => array('file', '/dev/null', 'w')), $pipes);

		$hasLock = \Test\Poll::until(function()
		{
			clearstatcache();

			return is_file($this->signal);
		}, 10);

		self::assertTrue($hasLock, 'the other request never took the lock, so this proves nothing');
	}

	/**
	 * @return bool
	 */
	private function addressIsInTheFile()
	{
		$file = file_get_contents(e107::getIPHandler()->getConfigDir().eIPHandler::BAN_FILE_HTACCESS.eIPHandler::BAN_FILE_EXTENSION);

		return strpos($file, self::ADDRESS) !== false || strpos($file, e107::getIPHandler()->ipEncode(self::ADDRESS)) !== false;
	}
}

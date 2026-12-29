<?php

/**
 * Covers when a sandbox's tree is taken down: {@see \Sandbox\Overlay}, with a stand-in for each mount command.
 */
class sandboxOverlayTest extends \Codeception\Test\Unit
{
	/** @var string */
	private $root;

	/** @var string */
	private $path;

	protected function _before()
	{
		require_once(codecept_root_dir('lib/sandbox/autoload.php'));
		$this->root = codecept_output_dir('sandbox-overlay-'.uniqid());
		$this->path = getenv('PATH');
		mkdir($this->root.'/bin', 0777, true);
		mkdir($this->root.'/state');
		$log = escapeshellarg($this->root.'/commands');
		$busy = escapeshellarg($this->root.'/busy');
		$this->standIn('mount', "echo \"mount \$*\" >>$log");
		$this->standIn('mountpoint', 'case "$*" in *"/tree"*) exit 0;; esac; exit 1');
		$this->standIn('sleep', 'echo "$1" >>'.escapeshellarg($this->root.'/sleeps'));
		$this->standIn('umount', <<<SH
left=\$(cat $busy)
if [ "\$1" != -l ] && [ "\$left" -gt 0 ]; then
	echo \$((left - 1)) >$busy
	echo "umount: \$1: target is busy." >&2
	exit 32
fi
echo "umount \$*" >>$log
SH
		);
		putenv('PATH='.$this->root.'/bin:'.$this->path);
	}

	protected function _after()
	{
		putenv('PATH='.$this->path);
		\Codeception\Util\FileSystem::deleteDir($this->root);
	}

	/**
	 * @dataProvider uses
	 * @param int $refusals how often umount finds the tree in use
	 */
	public function testATreeIsFrozenOnceNothingUsesIt($refusals)
	{
		$this->busyFor($refusals);
		$this->overlay()->freeze(array('/lower'));

		$commands = $this->commands();
		self::assertSame('umount '.$this->root.'/tree', $commands[0]);
		self::assertStringEndsWith(' '.$this->root.'/state/view', $commands[1]);
		self::assertCount(2, $commands);
		self::assertCount($refusals, $this->sleeps(), 'it waits before each new try');
	}

	public function uses()
	{
		return array(
			'free at once'       => array(0),
			'in use for a while' => array(3),
		);
	}

	public function testATreeStillInUseAfterTenSecondsIsNeverMadeALayer()
	{
		$this->busyFor(1000);
		try
		{
			$this->overlay()->freeze(array('/lower'));
		}
		catch(\RuntimeException $e)
		{
			self::assertStringContainsString($this->root.'/tree: target is busy', $e->getMessage());
			self::assertSame(array(), $this->commands());
			self::assertSame(10.0, round(array_sum($this->sleeps())));

			return;
		}
		self::fail('a tree that could still change was made a layer of the others');
	}

	public function testADiscardedTreeIsDetachedFromWhatWillNotLetGo()
	{
		$this->busyFor(3);
		self::assertTrue($this->overlay()->unmount());
		self::assertCount(3, $this->sleeps());

		$this->busyFor(1000);
		self::assertFalse($this->overlay()->unmount());

		self::assertSame(array('umount '.$this->root.'/tree', 'umount -l '.$this->root.'/tree'), $this->commands());
	}

	private function overlay()
	{
		return new \Sandbox\Overlay(new \Sandbox\Shell(), $this->root.'/tree', $this->root.'/state', $this->root.'/sessions');
	}

	private function busyFor($refusals)
	{
		file_put_contents($this->root.'/busy', "$refusals\n");
	}

	private function standIn($command, $script)
	{
		file_put_contents($this->root."/bin/$command", "#!/bin/sh\n$script\n");
		chmod($this->root."/bin/$command", 0755);
	}

	/** @return string[] the mounts and unmounts that worked, in order */
	private function commands()
	{
		return $this->logged('commands');
	}

	/** @return string[] the seconds of each wait */
	private function sleeps()
	{
		return $this->logged('sleeps');
	}

	private function logged($name)
	{
		$log = $this->root."/$name";

		return is_file($log) ? file($log, FILE_IGNORE_NEW_LINES) : array();
	}
}

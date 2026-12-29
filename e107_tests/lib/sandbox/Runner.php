<?php

namespace Sandbox;

/**
 * Runs one suite across workers, each test file (or, for a suite that serves no HTTP, each batch of files) in a sandbox of its own: a fresh overlay of the worktree and a fresh database cloned from the suite's template.
 */
class Runner
{
	/** A tmpfs holding every sandbox's upper layer and the run's scratch files; mounted once per container. */
	const STATE = '/srv/sbstate';

	/** Compiled scripts the suite processes share, which outlive a run. */
	const OPCACHE = '/srv/sbstate/opcache';

	/** The worktree, read-only: the bottom layer of every sandbox. */
	const BASE = '/srv/base';

	/** Where Apache serves sandbox sbN.web.test from (see docker/apache-vhost.conf). */
	const SANDBOXES = '/srv/sb';

	/** The web container's own name in the stack, at which Apache serves the worktree itself. */
	const WEB = 'web';

	const APP = '/var/www/html';

	/** What {@see Runner::run()} returns when no test ran, which `e107-tests run` tells apart when it runs several suites. */
	const NOTHING_RAN = 5;

	/** What a batch's process writes for the runner; anything else in its output (coverage, --html, RunFailed's list) is the user's and is kept. */
	const OWN_FILES = array('console.log', 'report.xml', 'files.txt', UpperLayer::VIOLATIONS, Boundary::TESTS, Selection::FAILED);

	/** @var Shell */
	private $shell;

	/** @var Databases */
	private $databases;

	/** @var Suite */
	private $suite;

	/** @var Timings */
	private $timings;

	/** @var array{codecept: string, loops: string, dump: string, base_path: string, output: string, value_options: string[]} */
	private $settings;

	/** @var array<string,int> */
	private $totals = array('tests' => 0, 'assertions' => 0, 'failures' => 0, 'errors' => 0, 'skipped' => 0);

	/** @var array[] [label, failed tests, leaks, why it crashed or null, where its output is kept] of every batch that did not pass */
	private $problems = array();

	/** @var Selection */
	private $selection;

	/** @var string[] what `-g failed` runs next time: RunFailed's lists of this run's batches, the tests that left their sandbox changed, and the files of a process that died */
	private $failed = array();

	/** @var \DOMElement[] */
	private $reports = array();

	/** @var Boundary|null */
	private $boundary;

	/** @var array[] attempts to reach past the sandbox that no test running at the time declared, as {@see Boundary::account()} gives them */
	private $undeclared = array();

	/** @var bool whether the boundary's recorder stopped before the run did */
	private $unrecorded = false;

	/** @var array<string,int> the worker of each batch that has run, by its output directory */
	private $workers = array();

	/**
	 * @param Shell $shell
	 * @param Databases $databases
	 * @param Suite $suite
	 * @param Timings $timings
	 * @param array $settings codecept: the command prefix of a suite process; loops: of this script's loops; dump: the suite's dump file; base_path: the site's subdirectory or ''; output: where results land; value_options: codecept run's options that take the argument after them as their value
	 */
	public function __construct(Shell $shell, Databases $databases, Suite $suite, Timings $timings, array $settings)
	{
		$this->shell = $shell;
		$this->databases = $databases;
		$this->suite = $suite;
		$this->timings = $timings;
		$this->settings = $settings;
	}

	/**
	 * @param int $worker
	 * @return string the worker's sandbox's own name, which the stack answers to as well
	 */
	public static function sandboxName($worker)
	{
		return "sb$worker";
	}

	/**
	 * @param int $worker
	 * @return string the name the worker's sandbox is served at
	 */
	public static function host($worker)
	{
		return self::sandboxName($worker).'.web.test';
	}

	/**
	 * @param int $jobs workers
	 * @param string[] $args codecept arguments; any naming a test file or directory narrows the run to it
	 * @return int exit status
	 */
	public function run($jobs, array $args)
	{
		$started = microtime(true);
		$run = substr(md5(uniqid('', true)), 0, 6);
		$scratch = self::STATE.'/run';
		$listed = $this->settings['output'].'/'.Selection::FAILED;
		$before = is_file($listed) ? file_get_contents($listed) : null;
		$this->selection = new Selection($this->suite, $args, $this->settings['value_options'], preg_split('/\r?\n/', (string) $before, -1, PREG_SPLIT_NO_EMPTY));
		if ($this->selection->fault() !== null)
		{
			fwrite(STDERR, 'error: '.$this->selection->fault()."\n");

			return 2;
		}
		if (!$this->selection->files())
		{
			echo $this->selection->emptiness()."\n";

			return self::NOTHING_RAN;
		}
		$this->prepare($scratch);
		if ($before !== null)
		{
			file_put_contents($listed, $before);
		}

		$this->databases->grantPrefix('e107_s');
		$pool = new Pool("$scratch/pool-$run");
		$this->boundary = Boundary::fromImage("$scratch/boundary", $this->shell, new ProcNet());
		try
		{
			return $this->boundary->raise($this->settings['loops']) ? $this->runWith($pool, $run, $scratch, $jobs, $started) : 2;
		}
		finally
		{
			$this->boundary->lower();
			$pool->stop();
			$this->sandbox(0)->unmount();
		}
	}

	/**
	 * @param Pool $pool
	 * @param string $run
	 * @param string $scratch
	 * @param int $jobs
	 * @param float $started
	 * @return int exit status
	 */
	private function runWith(Pool $pool, $run, $scratch, $jobs, $started)
	{
		$pool->startDropper($this->settings['loops']);
		foreach (array_merge($this->databases->named('e107_s'), $this->databases->named('e107_t')) as $stale)
		{
			$pool->release($stale);
		}

		$this->shell->run('cd '.escapeshellarg($this->suite->root()).' && '.$this->settings['codecept'].' build');
		$files = $this->selection->files();
		$jobs = max(1, min($jobs, count($files)));
		$failFast = (bool) preg_grep('/^(-f|--fail-fast)/', $this->selection->plainOptions());

		$template = "e107_t$run";
		$layers = $this->buildTemplate($template, $scratch);
		if ($layers === null)
		{
			$pool->release($template);
			$this->account(1);
			if ($this->unrecorded)
			{
				echo '!! '.$this->unrecordedNotice()."\n";
			}
			if ($this->undeclared)
			{
				echo "!! while it was built, e107 tried to reach past its sandbox, which the run refused:\n";
				$this->listUndeclared(1);
			}

			return 1;
		}
		$pool->startCloners($this->settings['loops'], $template, "e107_s{$run}_", $jobs + 1, 2);

		$batched = !$this->suite->servesHttp() || !$this->suite->isolatesFiles();
		$queue = new Queue($this->timings->estimate($this->suite->root(), $files), $jobs, $batched ? $this->selection->shares($jobs) : null);
		$total = $queue->count();
		$passthrough = $jobs === 1 && $batched;
		$running = array();
		$idle = range(1, $jobs);
		$done = 0;
		$number = 0;
		$stopping = false;

		while (!$queue->isEmpty() && !$stopping || $running)
		{
			foreach ($running as $worker => $batch)
			{
				if ($batch->isRunning())
				{
					continue;
				}
				unset($running[$worker]);
				$this->workers[$batch->dir] = $worker;
				$idle[] = $worker;
				$pool->release($batch->database);
				if (!$this->sandbox($worker)->unmount())
				{
					fwrite(STDERR, "!! sb$worker was still serving a request ten seconds after ".$batch->label()." ended, and was detached from under it\n");
				}
				$done += count($batch->files);
				$passed = $this->finish($batch, $done, $total, $passthrough);
				$stopping = $stopping || ($failFast && !$passed);
			}
			if ($idle && !$queue->isEmpty() && !$stopping && !$running && !$pool->isCloning())
			{
				throw new \RuntimeException("the database copies stopped coming; see $scratch/pool-$run/pool.log");
			}
			while ($idle && !$queue->isEmpty() && !$stopping && ($database = $pool->claim()) !== null)
			{
				$worker = array_shift($idle);
				$batch = new Batch(++$number, $queue->next(), $worker, $database, "$scratch/units/$number");
				if ($this->selection->readsFailedList())
				{
					file_put_contents($batch->dir.'/'.Selection::FAILED, implode("\n", $this->selection->failedIn($batch->files))."\n");
				}
				$overlay = $this->sandbox($worker);
				$overlay->mount($layers['lowers']);
				$batch->start($this->command($batch, $overlay, $layers, $this->selection->targets($batch), $this->selection->options($batch)), $passthrough);
				$running[$worker] = $batch;
			}
			usleep(5000);
		}

		$pool->release($template);
		$this->timings->save();
		$this->account($jobs);
		if ($this->failed)
		{
			file_put_contents($this->settings['output'].'/'.Selection::FAILED, implode("\n", array_unique($this->failed))."\n");
		}
		elseif ($this->totals['tests'] > 0)
		{
			@unlink($this->settings['output'].'/'.Selection::FAILED);
		}
		$this->writeReport();
		$this->summarise($jobs, microtime(true) - $started);

		return $this->passed() ? ($this->totals['tests'] === 0 ? self::NOTHING_RAN : 0) : 1;
	}

	/** @return bool */
	private function passed()
	{
		return empty($this->problems) && !$this->unrecorded && (empty($this->undeclared) || !$this->suite->declaresOutbound());
	}

	/**
	 * Hold the attempts the boundary recorded against what every test of the run, the site template's included, declared; the tests running at the time of one nobody declared join the failed list.
	 *
	 * @param int $jobs the workers the run had: with one, an attempt is told apart by the test that made it
	 */
	private function account($jobs)
	{
		$this->unrecorded = !$this->boundary->isRecording();
		$this->undeclared = $this->boundary->account($this->workers, $this->suite->root(), $jobs === 1);
		foreach ($this->suite->declaresOutbound() ? $this->undeclared : array() as $attempt)
		{
			$this->failed = array_merge($this->failed, $attempt['during']);
		}
	}

	/** Mount what every sandbox is made of, and clear what a run that never finished left mounted. */
	private function prepare($scratch)
	{
		$state = escapeshellarg(self::STATE);
		$base = escapeshellarg(self::BASE);
		$app = escapeshellarg(self::APP);
		$this->shell->run("set -e; mkdir -p $state $base ".escapeshellarg(self::SANDBOXES)
			."; awk '\$2 ~ \"^(".self::SANDBOXES."|".self::STATE.")/\" {print \$2}' /proc/mounts | sort -r | while read -r m; do umount -l \"\$m\"; done"
			."; mountpoint -q $state || mount -t tmpfs -o mode=0755 sandbox-state $state"
			."; mountpoint -q $base || { mount --bind $app $base && mount -o remount,bind,ro $base; }"
			."; rm -rf ".escapeshellarg($scratch)."; mkdir -p ".escapeshellarg($scratch).' '.escapeshellarg(self::OPCACHE));
		$this->shell->run('rm -rf '.escapeshellarg($this->settings['output']).'; mkdir -p '.escapeshellarg($this->settings['output']));
	}

	/**
	 * Build the database every sandbox starts from: the site its site-template test installs, kept with the files the install wrote; otherwise the suite's dump.
	 *
	 * @param string $template
	 * @param string $scratch
	 * @return array{lowers: string[], start: string}|null the lower layers every sandbox mounts and the tree they make, or null when the template could not be built
	 */
	private function buildTemplate($template, $scratch)
	{
		$layers = array('lowers' => array(self::BASE), 'start' => self::BASE);
		if (!$this->suite->hasSiteTemplate())
		{
			$this->databases->create($template, false);
			$this->databases->load($template, $this->settings['dump']);

			return $layers;
		}
		$this->databases->create($template, true);
		try
		{
			$overlay = $this->sandbox(0);
			$overlay->mount($layers['lowers']);
			$batch = new Batch(0, array(), 1, $template, "$scratch/units/template");
			$batch->start($this->command($batch, $overlay, $layers, array('-g', Suite::SITE_TEMPLATE_GROUP), array()), false);
			while ($batch->isRunning())
			{
				usleep(5000);
			}
			$this->workers[$batch->dir] = $batch->worker;
			$outcome = new Outcome($batch, $this->suite->root());
			if (!$outcome->passed() || $outcome->counts['tests'] === 0)
			{
				fwrite(STDERR, "!! the site every test starts from could not be built:\n".file_get_contents($batch->log()));

				return null;
			}
			$overlay->freeze($layers['lowers']);

			return array('lowers' => array($overlay->upper(), self::BASE), 'start' => $overlay->view());
		}
		finally
		{
			$this->databases->revoke($template);
		}
	}

	/** @param int $worker 0 for the template's sandbox, which shares the first worker's host */
	private function sandbox($worker)
	{
		$name = self::sandboxName(max(1, $worker));
		$mountPoint = self::SANDBOXES."/$name";
		if ($this->suite->servesHttp() && $this->settings['base_path'] !== '')
		{
			$mountPoint .= '/'.$this->settings['base_path'];
		}

		return new Overlay($this->shell, $mountPoint, self::STATE.'/'.($worker === 0 ? 'template' : $name), self::STATE."/sessions/$name");
	}

	/**
	 * @param Batch $batch
	 * @param Overlay $overlay
	 * @param array{lowers: string[], start: string} $layers
	 * @param string[] $targets
	 * @param string[] $args
	 * @return string
	 */
	private function command(Batch $batch, Overlay $overlay, array $layers, array $targets, array $args)
	{
		$base = $this->suite->servesHttp() && $this->settings['base_path'] !== '' ? $this->settings['base_path'].'/' : '';
		$params = array(
			'url' => 'http://'.self::host($batch->worker)."/$base",
			'db' => array('dbname' => $batch->database, 'populate' => false),
			'sandbox' => array('upper' => $overlay->upper(), 'start' => $layers['start']),
		);
		$wrapper = '';
		if ($this->suite->servesHttp())
		{
			$params['app_path'] = $overlay->mountPoint().'/';
		}
		else
		{
			$wrapper = escapeshellarg(__DIR__.'/in-sandbox').' '.escapeshellarg(dirname($overlay->upper())).' '.escapeshellarg($overlay->mountPoint()).' '.escapeshellarg(self::APP).' ';
		}

		$end = array_search('--', $args, true);
		$end = $end === false ? count($args) : $end;

		return 'cd '.escapeshellarg($this->suite->root()).' && E107_TEST_PARAMS='.escapeshellarg(json_encode($params, JSON_UNESCAPED_SLASHES))
			.' exec '.$wrapper.$this->settings['codecept'].' run '.escapeshellarg($this->suite->name()).' '
			.implode(' ', array_map('escapeshellarg', array_merge($targets, array_slice($args, 0, $end),
				array('--no-rebuild', '--xml=report.xml', '-o', 'settings: log_incomplete_skipped: true', '-o', 'paths: output: '.$batch->dir), array_slice($args, $end))));
	}

	/** @return bool whether the batch passed */
	private function finish(Batch $batch, $done, $total, $passthrough)
	{
		$outcome = new Outcome($batch, $this->suite->root());
		foreach ($outcome->counts as $count => $n)
		{
			$this->totals[$count] += $n;
		}
		$this->reports = array_merge($this->reports, $outcome->suites);
		$this->timings->record(count($batch->files) === 1 ? array($batch->files[0] => $batch->seconds) : $outcome->seconds);

		if ($outcome->failed)
		{
			$this->failed = array_merge($this->failed, file($batch->dir.'/'.Selection::FAILED, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
		}
		foreach ($outcome->leaks as $leak)
		{
			$this->failed[] = $leak['name'];
		}
		if ($outcome->crashed !== null)
		{
			$this->failed = array_merge($this->failed, $batch->files);
		}
		$passed = $outcome->passed();
		$keep = count($batch->files) === $total ? $this->settings['output'] : $this->settings['output'].'/'.$batch->label();
		if (!$passed || array_diff(scandir($batch->dir), array('.', '..'), self::OWN_FILES))
		{
			$this->shell->run('mkdir -p '.escapeshellarg($keep).' && cp -r '.escapeshellarg($batch->dir).'/. '.escapeshellarg($keep));
		}
		if (!$passed)
		{
			$this->problems[] = array($batch->label(), $outcome->failed, $outcome->leaks, $outcome->crashed, $keep);
		}
		if (!$passthrough)
		{
			printf("%s [%d/%d] %s, worker %d, %.1fs\n%s", $passed ? 'OK  ' : 'FAIL', $done, $total, $batch->label(), $batch->worker, $batch->seconds,
				self::body(file_get_contents($batch->log())));
		}

		return $passed;
	}

	/** A batch's log without the banner and the summary every process prints. */
	private static function body($log)
	{
		$lines = array();
		foreach (preg_split('/\r?\n/', $log) as $line)
		{
			if (!preg_match('/^(Codeception PHP Testing Framework|Powered by PHPUnit|Running with seed|Time: |OK \(|OK, but |FAILURES!$|ERRORS!$|WARNINGS!$|Tests: \d+, Assertions: |run with `-v` |- (JUNIT )?XML report generated in |\S.* Tests \(\d+\) -+$|-+$|\s*$)/', preg_replace('/\e\[[0-9;]*m/', '', $line)))
			{
				$lines[] = $line;
			}
		}

		return $lines ? implode("\n", $lines)."\n" : '';
	}

	private function writeReport()
	{
		$dom = new \DOMDocument('1.0', 'UTF-8');
		$dom->formatOutput = true;
		$root = $dom->appendChild($dom->createElement('testsuites'));
		foreach ($this->reports as $suite)
		{
			$root->appendChild($dom->importNode($suite, true));
		}
		$leaks = $dom->createElement('testsuite');
		$leaks->setAttribute('name', 'sandbox audit');
		foreach ($this->problems as $problem)
		{
			foreach ($problem[2] as $leak)
			{
				$case = $leaks->appendChild($dom->createElement('testcase'));
				$case->setAttribute('name', $leak['test']);
				$case->appendChild($dom->createElement('failure', htmlspecialchars(self::describe($leak))));
			}
		}
		$root->appendChild($leaks);
		$outbound = $dom->createElement('testsuite');
		$outbound->setAttribute('name', 'network boundary');
		foreach ($this->suite->declaresOutbound() ? $this->undeclared : array() as $attempt)
		{
			$case = $outbound->appendChild($dom->createElement('testcase'));
			$case->setAttribute('name', Boundary::describe($attempt));
			$case->appendChild($dom->createElement('failure', htmlspecialchars(self::during($attempt))));
		}
		$root->appendChild($outbound);
		$dom->save($this->settings['output'].'/report.xml');
	}

	private static function describe(array $leak)
	{
		$lines = array();
		foreach (array('new' => 'new paths', 'modified' => 'worktree files modified', 'deleted' => 'worktree files deleted') as $kind => $title)
		{
			if (!empty($leak[$kind]))
			{
				$lines[] = "$title: ".implode(', ', $leak[$kind]);
			}
		}

		return implode('; ', $lines);
	}

	private function summarise($jobs, $seconds)
	{
		$t = $this->totals;
		printf("\n%s: %d tests, %d assertions, %d failures, %d errors, %d skipped; %d worker%s, %.1fs\n",
			$this->suite->name(), $t['tests'], $t['assertions'], $t['failures'], $t['errors'], $t['skipped'], $jobs, $jobs === 1 ? '' : 's', $seconds);
		if ($this->passed())
		{
			if ($t['tests'] === 0)
			{
				echo $this->selection->emptiness()."\n";
			}
			elseif ($t['skipped'] === 0)
			{
				echo "OK ({$t['tests']} tests, {$t['assertions']} assertions)\n";
			}
			else
			{
				echo "OK, but incomplete, skipped, or useless tests!\nTests: {$t['tests']}, Assertions: {$t['assertions']}, Skipped: {$t['skipped']}.\n";
			}
			if ($this->undeclared)
			{
				echo "!! e107 tried to reach past its sandbox, which the run refused; this tree's suites predate declaring it, so it fails nothing:\n";
				$this->listUndeclared($jobs);
			}

			return;
		}
		echo "FAILURES!\n";
		foreach ($this->problems as $problem)
		{
			list($label, $failed, $leaks, $crashed, $keep) = $problem;
			echo "  $label".($crashed !== null ? ": $crashed" : '').", output in $keep/\n";
			foreach ($failed as $test)
			{
				echo "    failed: $test\n";
			}
			foreach ($leaks as $leak)
			{
				echo '    left its sandbox changed: '.$leak['test'].': '.self::describe($leak)."\n";
			}
		}
		if ($this->unrecorded)
		{
			echo '  '.$this->unrecordedNotice()."\n";
		}
		if ($this->undeclared)
		{
			echo "  e107 tried to reach past its sandbox, which a run refuses, and no test running at the time declared it:\n";
			$this->listUndeclared($jobs);
			echo "  A test reaches its site at its sandbox's URL alone, never at the worktree's own. If e107 should reach past the stack, the test that makes it declares the host with \$I->expectOutboundRequest('<host>'); if not, find what made it try.\n";
			if ($jobs > 1)
			{
				echo "  The tests running at the time are on the failed list; to see which of them made each attempt, run them on one worker:\n"
					.'    e107-tests run '.Shell::words(array_merge(array($this->suite->name(), '--jobs', '1', '-g', Selection::FAILED), $this->selection->plainOptions()))."\n";
			}
		}
	}

	/** @return string that the boundary's recorder stopped before the run did, and where its output is */
	private function unrecordedNotice()
	{
		return "the network boundary's recorder stopped before the run did, so what came after went unrecorded; see ".$this->boundary->log();
	}

	private function listUndeclared($jobs)
	{
		foreach ($this->undeclared as $attempt)
		{
			echo '    '.Boundary::describe($attempt).($jobs === 1 ? ', '.self::during($attempt) : '')."\n";
		}
	}

	private static function during(array $attempt)
	{
		return $attempt['during'] ? 'during '.implode(', ', $attempt['during']) : 'outside any test';
	}
}

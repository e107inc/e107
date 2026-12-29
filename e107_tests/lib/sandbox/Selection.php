<?php

namespace Sandbox;

use Codeception\Util\PathResolver;

/**
 * The test files a run's codecept arguments select, and the arguments that make one codecept process run a batch of them.
 *
 * Keep this class in PHP 5.6 syntax: the unit suite runs on 5.6.
 */
class Selection
{
	/** The list Codeception's RunFailed extension keeps of the tests that failed, which `-g failed` runs again. */
	const FAILED = 'failed';

	/** @var Suite */
	private $suite;

	/** @var string[] the arguments that name tests */
	private $names = array();

	/** @var string[] the other arguments */
	private $options = array();

	/** @var string[] */
	private $files = array();

	/** @var string the `:test` filter of the one name given, or '' */
	private $filter;

	/** @var string[] the entries of the failed list that `-g failed` selects, less those whose files are gone */
	private $failed = array();

	/** @var bool whether `-g failed` is the whole selection, so the list says which tests of each file to run */
	private $failedOnly;

	/** @var array<string,string|null> what {@see Selection::pathTo()} found, by folder */
	private $paths = array();

	/**
	 * @param Suite $suite
	 * @param string[] $args the run's codecept arguments
	 * @param string[] $valueOptions codecept's options that take the argument after them as their value
	 * @param string[] $failed RunFailed's list from the run before, in which Codeception 4 has a plugin's unit tests by absolute path
	 */
	public function __construct(Suite $suite, array $args, array $valueOptions, array $failed)
	{
		$this->suite = $suite;
		foreach ($args as $i => $arg)
		{
			if ($arg === '' || $arg[0] === '-' || ($i > 0 && in_array($args[$i - 1], $valueOptions, true)))
			{
				$this->options[] = $arg;
				continue;
			}
			$this->names[] = $arg;
			$this->files = array_merge($this->files, $suite->files($arg));
		}
		$this->filter = count($this->names) === 1 ? Suite::split($this->names[0])[1] : '';

		$groups = self::groups($this->options);
		$this->failedOnly = $groups === array(self::FAILED);
		$all = $suite->allFiles();
		if (in_array(self::FAILED, $groups, true))
		{
			$relative = array_map(function ($entry)
			{
				return PathResolver::getRelativeDir($entry, $this->suite->root());
			}, $failed);
			$this->failed = array_values(array_filter($relative, function ($entry) use ($all)
			{
				return in_array(self::fileOf($entry), $all, true);
			}));
		}
		if (!$this->names)
		{
			$this->files = $this->failedOnly ? $all : $suite->files();
		}
		if ($this->failedOnly)
		{
			$this->files = array_intersect($this->files, array_map(array(__CLASS__, 'fileOf'), $this->failed));
		}
		$this->files = array_values(array_unique($this->files));
		sort($this->files);
	}

	/** @return string[] the files to run, relative to the project directory; none if a name leads nowhere */
	public function files()
	{
		return $this->missing() ? array() : $this->files;
	}

	/** @return string|null why codecept cannot run the selection as asked, or null if it can */
	public function fault()
	{
		$filters = array_filter($this->names, function ($name)
		{
			return Suite::split($name)[1] !== '';
		});
		if ($filters && $this->failedOnly)
		{
			return '-g failed runs the tests on its list, so it takes no :test filter; name the file whole, or run the filter without -g failed';
		}
		if ($filters && count($this->names) > 1)
		{
			return 'a :test filter picks tests from one named file at a time, as codecept takes it; name the others whole, or run them apart';
		}
		if ($this->failedOnly && preg_grep('/^--(filter|grep)(=|$)/', $this->options) && count($this->files) > count($this->filesOf($this->suite->folder())))
		{
			return "-g failed picks a plugin's tests with a filter, and codecept takes one, so leave out --filter and --grep";
		}

		return null;
	}

	/** @return string that the selection holds no test, and why */
	public function emptiness()
	{
		$suite = $this->suite->name();
		$missing = $this->missing();

		return 'No test ran: '.($missing
				? 'there is no '.Shell::words($missing).'.'
				: "none of the $suite suite's tests matches `".Shell::words(array_merge($this->names, self::withoutColours($this->options))).'`.')
			.($this->names ? " The $suite suite's tests are the files ending in Test.php or Cest.php in tests/$suite/ and in a plugin's ../e107_plugins/<plugin>/tests/$suite/." : '');
	}

	/** @return string[] the run's options less those that pick groups or colours, for running its failed tests again */
	public function plainOptions()
	{
		return self::withoutColours(self::withoutGroups($this->options));
	}

	/**
	 * Which files one process can run together. Codecept takes one path, or a list of files from the suite's own folder; a list adds to the groups the user picks rather than narrowing them, and takes no `:test` filter.
	 *
	 * @param int $jobs workers
	 * @return array<string,string> by file, a value that those files alone share
	 */
	public function shares($jobs)
	{
		$listable = !$this->suite->isolatesFiles() || $this->failedOnly || ($this->filter === '' && !self::groups($this->options));
		$shares = array();
		foreach ($this->files as $file)
		{
			$folder = $this->suite->folderOf($file);
			$together = $folder === $this->suite->folder() && $listable || $jobs === 1 && !$this->failedOnly && $this->pathTo($folder) !== null;
			$shares[$file] = $together ? $folder : $file;
		}

		return $shares;
	}

	/**
	 * @param Batch $batch files that {@see Selection::shares()} lets run together
	 * @return string[] the codecept arguments that select them, which go before {@see Selection::options()}
	 */
	public function targets(Batch $batch)
	{
		$folder = $this->suite->folderOf($batch->files[0]);
		if ($this->failedOnly)
		{
			return $folder === $this->suite->folder() ? array() : array($this->failedTestsOf($batch->files[0]));
		}
		if (count($batch->files) === 1)
		{
			return array($batch->files[0].$this->filter);
		}
		if (count($batch->files) === count($this->filesOf($folder)) && $this->pathTo($folder) !== null)
		{
			return $this->names ? array($this->pathTo($folder).$this->filter) : array();
		}
		file_put_contents($batch->dir.'/files.txt', implode("\n", $batch->files)."\n");

		return array('-o', 'groups: sandbox: '.$batch->dir.'/files.txt', '-g', 'sandbox');
	}

	/**
	 * @param Batch $batch
	 * @return string[] the user's options for the batch's process: without `-g failed` for a plugin's file, whose failed tests {@see Selection::targets()} names, as codecept looks for a group's tests in the suite's own folder
	 */
	public function options(Batch $batch)
	{
		return $this->failedOnly && $this->suite->folderOf($batch->files[0]) !== $this->suite->folder() ? self::withoutGroups($this->options) : $this->options;
	}

	/** @return bool whether the run picks tests from the failed list, so each batch needs its share of it */
	public function readsFailedList()
	{
		return (bool) $this->failed;
	}

	/**
	 * @param string[] $files
	 * @return string[] the entries of the failed list for $files
	 */
	public function failedIn(array $files)
	{
		return array_values(array_filter($this->failed, function ($entry) use ($files)
		{
			return in_array(self::fileOf($entry), $files, true);
		}));
	}

	/** @return string[] the names that lead to no file or directory */
	private function missing()
	{
		return array_filter($this->names, function ($name)
		{
			return $this->suite->locate($name) === null;
		});
	}

	/** @return string[] the selected files in $folder */
	private function filesOf($folder)
	{
		return array_values(array_filter($this->files, function ($file) use ($folder)
		{
			return $this->suite->folderOf($file) === $folder;
		}));
	}

	/**
	 * @param string $folder
	 * @return string|null a path that holds every selected file in $folder and no other test of the suite, or null if there is none
	 */
	private function pathTo($folder)
	{
		if (!array_key_exists($folder, $this->paths))
		{
			$this->paths[$folder] = null;
			$files = $this->filesOf($folder);
			foreach (array_merge(array($folder), array_map(array($this->suite, 'locate'), $this->names)) as $path)
			{
				if ($this->suite->folderOf($path) === $folder && $this->suite->files($path) === $files)
				{
					$this->paths[$folder] = $path;
					break;
				}
			}
		}

		return $this->paths[$folder];
	}

	/** @return string $file with a filter for its tests on the failed list, or $file alone if the list has it whole */
	private function failedTestsOf($file)
	{
		$tests = array_unique(array_map(function ($entry) use ($file)
		{
			return (string) substr($entry, strlen($file) + 1);
		}, $this->failedIn(array($file))));

		return in_array('', $tests, true) ? $file : $file.'::('.implode('|', $tests).')\b';
	}

	/**
	 * @param string $entry an entry of RunFailed's list: a test file, with the test after a colon
	 * @return string the file
	 */
	private static function fileOf($entry)
	{
		return preg_replace('/\.php:.*$/s', '.php', $entry);
	}

	/** @return string[] the groups `-g` selects */
	private static function groups(array $options)
	{
		$groups = array();
		foreach ($options as $i => $option)
		{
			if (in_array($option, array('-g', '--group'), true) && isset($options[$i + 1]))
			{
				$groups[] = $options[$i + 1];
			}
			elseif (preg_match('/^(?:-g|--group=)(.+)$/', $option, $m))
			{
				$groups[] = $m[1];
			}
		}

		return array_values(array_unique($groups));
	}

	/** @return string[] $options without those that pick groups */
	private static function withoutGroups(array $options)
	{
		$kept = array();
		for ($i = 0; $i < count($options); $i++)
		{
			if (in_array($options[$i], array('-g', '--group'), true))
			{
				$i++;
			}
			elseif (!preg_match('/^(-g.|--group=)/', $options[$i]))
			{
				$kept[] = $options[$i];
			}
		}

		return $kept;
	}

	/** @return string[] $options without those that pick colours */
	private static function withoutColours(array $options)
	{
		return array_values(preg_grep('/^--(no-)?colors$/', $options, PREG_GREP_INVERT));
	}
}

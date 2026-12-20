<?php

namespace Helper;

use Codeception\Module as CodeceptionModule;

/** A module that drives the app under test through whichever browser and app helper the suite enabled. */
abstract class AppFixture extends CodeceptionModule
{
	/** @var array<string,true> the module's own probes it wrote and has not deleted, by file */
	private $ownProbes = array();

	/**
	 * @return Acceptance|Webdriver
	 */
	protected function app()
	{
		foreach (array('\Helper\Acceptance', '\Helper\Webdriver') as $name)
		{
			if ($this->hasModule($name))
			{
				return $this->getModule($name);
			}
		}

		throw new \RuntimeException(get_class($this).' needs Helper\Acceptance or Helper\Webdriver');
	}

	/**
	 * @return \Codeception\Module\PhpBrowser|\Codeception\Module\WebDriver
	 */
	protected function browser()
	{
		foreach (array('PhpBrowser', 'WebDriver') as $name)
		{
			if ($this->hasModule($name))
			{
				return $this->getModule($name);
			}
		}

		throw new \RuntimeException(get_class($this).' needs PhpBrowser or WebDriver');
	}

	/**
	 * @return SiteDb
	 */
	protected function db()
	{
		return $this->getModule('\Helper\SiteDb');
	}

	/**
	 * Run the module's own probe $file, writing $source first when the module has not written it or a reap took it back.
	 *
	 * @param string $file
	 * @param string $source
	 * @param string $query
	 * @return string probe output
	 */
	protected function runOwnProbe($file, $source, $query)
	{
		if (!isset($this->ownProbes[$file]) || AppFileRegistry::wasReaped($file))
		{
			$this->app()->writeAppFile($file, $source);
			$this->ownProbes[$file] = true;
		}

		return $this->getModule('\Helper\Probe')->_probe($file, $query);
	}

	/**
	 * Delete the module's own probe $file, if the module wrote it.
	 *
	 * @param string $file
	 * @return void
	 */
	protected function deleteOwnProbe($file)
	{
		if (!isset($this->ownProbes[$file]))
		{
			return;
		}

		$this->app()->deleteAppFile($file);
		unset($this->ownProbes[$file]);
	}
}

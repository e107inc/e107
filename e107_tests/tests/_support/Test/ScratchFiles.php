<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace Test;

/**
 * Throwaway folders, under the system temp dir unless a test names another, and removal of the files a test stages anywhere.
 */
trait ScratchFiles
{
	/** @var string[] */
	private $scratchDirs = array();

	/**
	 * A fresh, empty directory, removed by {@see ScratchFiles::removeScratch()}.
	 *
	 * @param string      $label
	 * @param string|null $parent the folder to make it in, with a trailing slash; the system temp dir when null
	 * @return string with a trailing slash
	 */
	protected function makeScratchDir($label, $parent = null)
	{
		$dir = ($parent === null ? sys_get_temp_dir().'/' : $parent).'e107_'.$label.'_'.uniqid('', true).'/';
		mkdir($dir, 0777, true);
		$this->scratchDirs[] = $dir;

		return $dir;
	}

	/**
	 * The media folder's temp/, which a fresh test site lacks; one made here is removed by {@see ScratchFiles::removeScratch()}.
	 *
	 * @return string with a trailing slash
	 */
	protected function makeMediaTemp()
	{
		$dir = e_MEDIA.'temp/';

		if(!is_dir($dir))
		{
			mkdir($dir, 0755, true);
			$this->scratchDirs[] = $dir;
		}

		return $dir;
	}

	/**
	 * Write a file, making the folders above it.
	 *
	 * @param string $path
	 * @param string $contents
	 * @return string $path
	 */
	protected function writeScratchFile($path, $contents)
	{
		if(!is_dir(dirname($path)))
		{
			mkdir(dirname($path), 0777, true);
		}

		file_put_contents($path, $contents);

		return $path;
	}

	/**
	 * Remove every directory {@see ScratchFiles::makeScratchDir()} and {@see ScratchFiles::makeMediaTemp()} made; call it from _after().
	 *
	 * @return void
	 */
	protected function removeScratch()
	{
		foreach($this->scratchDirs as $dir)
		{
			self::removeTree($dir);
		}

		$this->scratchDirs = array();
	}

	/**
	 * @param string[] $paths files a test staged or made, removed where they are still there
	 * @return void
	 */
	protected static function removeFiles(array $paths)
	{
		foreach(array_filter($paths, 'is_file') as $path)
		{
			unlink($path);
		}
	}

	/**
	 * @param string $dir
	 * @return void
	 */
	protected static function removeTree($dir)
	{
		if(!is_dir($dir))
		{
			return;
		}

		@chmod($dir, 0755);

		foreach(array_diff(scandir($dir), array('.', '..')) as $entry)
		{
			$path = rtrim($dir, '/').'/'.$entry;

			if(is_dir($path) && !is_link($path))
			{
				self::removeTree($path);
			}
			else
			{
				@unlink($path);
			}
		}

		@rmdir($dir);
	}
}

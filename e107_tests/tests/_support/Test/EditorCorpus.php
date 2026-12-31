<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace Test;

/**
 * The stored bodies the editor tests share, which tests/_data/editor/corpus.php lists and describes.
 */
final class EditorCorpus
{
	/** A fixture whose stored text the editor's own output rewrites. */
	const REWRITTEN = 'plain_text';

	/**
	 * @return array[] every fixture, by its name
	 */
	public static function fixtures()
	{
		return require codecept_data_dir('editor/corpus.php');
	}

	/**
	 * @return array[] every entry of tests/_data/editor/ledger.php, by the fixture or the action it is kept for
	 */
	public static function ledger()
	{
		return require codecept_data_dir('editor/ledger.php');
	}

	/**
	 * @param callable|null $accepts given a fixture, whether it is a case; null for every fixture
	 * @return array[] the name of each fixture as a data set of its own, by that name
	 */
	public static function cases($accepts = null)
	{
		$names = array();

		foreach(self::fixtures() as $name => $fixture)
		{
			if($accepts === null || call_user_func($accepts, $fixture))
			{
				$names[] = $name;
			}
		}

		return array_combine($names, array_map(function ($name)
		{
			return array($name);
		}, $names));
	}

	/**
	 * @param string $name
	 * @return string the fixture's stored body
	 */
	public static function stored($name)
	{
		$fixtures = self::fixtures();

		return $fixtures[$name]['stored'];
	}
}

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
 * e107's editor as the editor tests set it, here and in a booted child, and what the text areas of a page say; for subclasses of {@see Unit}.
 */
trait EditorAreas
{
	/**
	 * @return callable puts e107's editor back; until then it is the bbcode editor
	 */
	protected static function editorOff()
	{
		$editor = \e107::wysiwyg(null, true);
		\e107::wysiwyg(false);

		return static function () use ($editor)
		{
			\e107::wysiwyg($editor);
		};
	}

	/**
	 * @return callable puts the preferences and e107's editor back; until then the editor preference is on and no editor area is drawn yet
	 */
	protected function editorPreferenceOn()
	{
		$restorePrefs = $this->withCorePrefs(self::editorPrefs());
		$restoreEditor = self::editorOff();

		return static function () use ($restorePrefs, $restoreEditor)
		{
			$restoreEditor();
			$restorePrefs();
		};
	}

	/**
	 * @param callable $run
	 * @return mixed what $run returns, run with the editor preference on and no editor area drawn yet; the editor state is put back after
	 */
	protected function withEditorPreference($run)
	{
		$restore = $this->editorPreferenceOn();

		try
		{
			return $run();
		}
		finally
		{
			$restore();
		}
	}

	/**
	 * @param mixed    $listed what the request holds under e-untouched, or null for nothing
	 * @param callable $run
	 * @return mixed what $run returns, run as {@see EditorAreas::withEditorPreference()} runs it with only that in the request; the request is put back after, and what the form handler kept of it is dropped
	 */
	protected function withRequestListing($listed, $run)
	{
		$post = $_POST;
		$_POST = ($listed === null) ? array() : array('e-untouched' => $listed);

		try
		{
			return $this->withEditorPreference($run);
		}
		finally
		{
			$_POST = $post;
			\e107::setRegistry('core/form/untouched', null);
		}
	}

	/**
	 * @return string PHP for a booted child's seed that turns the editor preference on
	 */
	protected static function editorSeed()
	{
		$seed = 'e107::getConfig()';

		foreach(self::editorPrefs() as $name => $value)
		{
			$seed .= '->set('.var_export($name, true).', '.var_export($value, true).')';
		}

		return $seed.'; ';
	}

	/**
	 * @param string     $script path under the app root, e.g. 'e107_admin/ugflag.php'
	 * @param string     $query  the query string
	 * @param array|null $post   what to post to it, or null to fetch it
	 * @param string     $seed   PHP to run first
	 * @return string the page, opened in a booted child as the CLI main admin with the editor preference on; fails where the page died
	 */
	protected function editorPage($script, $query, $post = null, $seed = '')
	{
		putenv('QUERY_STRING='.$query);

		try
		{
			$page = $this->renderInBootedCli($script, $seed.'e107::getUser()->setData(e107::user(USERID)); '.self::editorSeed().self::postSeed($post), '', array('e_ADMIN_AREA' => true));
		}
		finally
		{
			putenv('QUERY_STRING');
		}

		self::assertStringNotContainsString('Fatal error', $page, "the page died:\n".$page);

		return $page;
	}

	/**
	 * @return string PHP for a booted child's seed that takes the {@see CoreTableLock}
	 */
	protected static function lockedCoreTableSeed()
	{
		return 'require_once('.var_export(__DIR__.'/CoreTableLock.php', true).'); \Test\CoreTableLock::take(); ';
	}

	/**
	 * @param array $prefs core preferences to store, through the preference object in a booted child
	 * @return void
	 */
	private function haveStoredCorePrefs(array $prefs)
	{
		$this->runInBootedCli('e107::getConfig()->setPref('.var_export($prefs, true).')->save(false, true, false);');
	}

	/**
	 * @param string $page
	 * @param string $names a regular expression, without delimiters, that the name of each text area to read matches
	 * @return bool[] by the name of each such text area, in the order of the names, whether it says an untouched text is kept; fails where the page has none, or two of one name
	 */
	protected function areaMarks($page, $names)
	{
		self::assertGreaterThan(0, preg_match_all("#<textarea name='(".$names.")'[^>]*>#", $page, $areas, PREG_SET_ORDER), "the page has no such text area:\n".$page);
		$marks = array();

		foreach($areas as $area)
		{
			$marks[$area[1]] = strpos($area[0], " data-keeps-untouched='1'") !== false;
		}

		self::assertCount(count($areas), $marks, "the page has two text areas of one name:\n".$page);
		ksort($marks);

		return $marks;
	}

	/**
	 * @param string $page
	 * @param string $name
	 * @return string the text area of that name, from its start tag to its end tag; fails where the page has none
	 */
	protected function textArea($page, $name)
	{
		self::assertSame(1, preg_match("#<textarea name='".preg_quote($name, '#')."'[^>]*>.*?</textarea>#s", $page, $area), "the page does not have the text area:\n".$page);

		return $area[0];
	}

	/**
	 * @param string $page
	 * @param string $name
	 * @return bool whether the text area of that name says an untouched text is kept; fails where the page has none
	 */
	protected function marked($page, $name)
	{
		return strpos(strstr($this->textArea($page, $name), '>', true), " data-keeps-untouched='1'") !== false;
	}

	/**
	 * @return array the editor preference, as {@see Unit::withCorePrefs()} takes it
	 */
	private static function editorPrefs()
	{
		return array('wysiwyg' => true, 'wysiwyg_list' => array('tinymce4' => 'TinyMce4'));
	}
}

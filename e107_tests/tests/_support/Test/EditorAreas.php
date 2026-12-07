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
	 * @return array the editor preference, as {@see Unit::withCorePrefs()} takes it
	 */
	private static function editorPrefs()
	{
		return array('wysiwyg' => true, 'wysiwyg_list' => array('tinymce4' => 'TinyMce4'));
	}
}

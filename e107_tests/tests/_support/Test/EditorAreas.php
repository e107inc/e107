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
}

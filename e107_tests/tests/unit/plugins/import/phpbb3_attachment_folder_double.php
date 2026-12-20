<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

/**
 * Stands in for {@see e107forum::getAttachmentPath()}, with one folder per poster under a test root.
 */
class phpbb3_attachment_folder_double
{
	/** @var string */
	private $root;

	/**
	 * @param string $root the folder that stands in for the forum's attachments folder, with a trailing slash
	 */
	public function __construct($root)
	{
		$this->root = $root;
	}

	/**
	 * @param int $user
	 * @param bool $create
	 * @return string
	 */
	public function getAttachmentPath($user, $create = false)
	{
		$dir = $this->root.'poster_'.(int) $user;

		if ($create && !is_dir($dir))
		{
			mkdir($dir, 0755, true);
		}

		return $dir.'/';
	}
}

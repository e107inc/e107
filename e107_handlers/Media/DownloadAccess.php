<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\Media;

/**
 * The Downloads plugin's checks on a file that request.php is about to send as a media item.
 *
 * @internal
 */
final class DownloadAccess
{
	/** @var \e_db */
	private $db;

	/** @var \e_parse */
	private $tp;

	/**
	 * @param \e_db $db
	 * @param \e_parse $tp
	 */
	public function __construct(\e_db $db, \e_parse $tp)
	{
		$this->db = $db;
		$this->tp = $tp;
	}

	/**
	 * Whether a download uses the file at $path and none of the downloads using it lets the visitor fetch it; also true when the downloads cannot be read.
	 *
	 * @param string $path canonical path of the file
	 * @return bool
	 */
	public function withholds($path)
	{
		if(!$this->db->isTable('download'))
		{
			return false;
		}

		$downloads = $this->downloads();

		if($downloads === null)
		{
			return true;
		}

		$withheld = false;

		foreach($downloads as $row)
		{
			if(!in_array($path, $this->sentFiles($row['download_url']), true))
			{
				continue;
			}

			if(!empty($row['download_active']) && check_class($row['download_category_class']) && check_class($row['download_class']))
			{
				return false;
			}

			$withheld = true;
		}

		return $withheld;
	}

	/**
	 * @return array[]|null every download row with its category's download_category_class (null when the category is gone), or null when the tables cannot be read
	 */
	private function downloads()
	{
		if($this->db->select('download_category', 'download_category_id, download_category_class') === false)
		{
			return null;
		}

		$categories = array();

		while($row = $this->db->fetch())
		{
			$categories[$row['download_category_id']] = $row['download_category_class'];
		}

		if($this->db->select('download', 'download_url, download_active, download_class, download_category') === false)
		{
			return null;
		}

		$downloads = array();

		while($row = $this->db->fetch())
		{
			$row['download_category_class'] = isset($categories[$row['download_category']]) ? $categories[$row['download_category']] : null;
			$downloads[] = $row;
		}

		return $downloads;
	}

	/**
	 * The canonical paths of the files the Downloads plugin's request.php sends for a stored download address: one per folder it can run from.
	 *
	 * @param string $address download_url as stored
	 * @return string[]
	 */
	private function sentFiles($address)
	{
		$url = $this->tp->replaceConstants($address);

		foreach(array('http://', 'ftp://', 'https://') as $scheme)
		{
			if(strpos($url, $scheme) !== false)
			{
				return array();
			}
		}

		if(file_exists(e_DOWNLOAD.$url))
		{
			return array(realpath(e_DOWNLOAD.$url));
		}

		$asStored = (strpos($address, '{') === 0 || \e_file::isAbsolutePath($url)) ? array($url) : array($url, e_PLUGIN.'download/'.$url);
		$sent = array();

		foreach($asStored as $stored)
		{
			foreach(array($stored, e_UPLOAD.$url) as $candidate)
			{
				if(file_exists($candidate))
				{
					$sent[] = realpath($candidate);
					break;
				}
			}
		}

		return $sent;
	}
}

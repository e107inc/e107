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
 * A remote host that answers with whatever the test says, without a network; declared once the provider is loaded.
 */
class import_remote_image_double extends rss_import
{
	/** @var string bytes the remote host answers with */
	public $bytes = '';

	/** @var boolean whether the remote host answers at all */
	public $reachable = true;

	/** @var array every URL the importer asked for */
	public $requested = array();

	/** @var boolean whether to fetch through the real, guarded fetch instead of answering */
	public $realFetch = false;

	public function fetchRemoteFile($url, $localName)
	{
		$this->requested[] = $url;

		if($this->realFetch)
		{
			return parent::fetchRemoteFile($url, $localName);
		}

		if(!$this->reachable)
		{
			return false;
		}

		return file_put_contents(e_TEMP.$localName, $this->bytes) !== false;
	}

	public function storeRemoteImage($url, $dir, $prefix = '')
	{
		return $this->importRemoteImage($url, $dir, $prefix);
	}
}

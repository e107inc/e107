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
 * An imported site that answers every page with the same markup, without a network; declared once the provider is loaded.
 */
class html_import_fetch_double extends html_import
{
	/** @var string the markup every page answers with */
	public $page = '<p>A page of the old site.</p>';

	/** @var array every URL the importer asked for */
	public $requested = array();

	public function fetchRemoteFile($url, $localName)
	{
		$this->requested[] = $url;

		return file_put_contents(e_TEMP.$localName, $this->page) !== false;
	}
}

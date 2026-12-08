<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

if (!defined('e107_INIT')) { exit; }

class import_setup
{
	/** @var string the plugin's folder, with a trailing slash */
	protected $folder;

	public function __construct()
	{
		$this->folder = e_PLUGIN.'import/';
	}

	/**
	 * @param e107plugin $plugin
	 * @return void
	 */
	public function install_post($plugin)
	{
		$this->deleteRetiredFiles();
	}

	/**
	 * @return bool true while the retired HTML provider is still on disk, whatever the installed version
	 */
	public function upgrade_required()
	{
		return file_exists($this->provider());
	}

	/**
	 * @param e107plugin $plugin
	 * @return void
	 */
	public function upgrade_post($plugin)
	{
		$this->deleteRetiredFiles();
	}

	/**
	 * Deletes what the HTML provider left on a site upgraded in place, warning the admin when its class file stays.
	 *
	 * @return void
	 */
	private function deleteRetiredFiles()
	{
		$icon = $this->folder.'images/html.png';

		if(file_exists($icon))
		{
			@unlink($icon);
		}

		$provider = $this->provider();

		if(file_exists($provider) && !@unlink($provider))
		{
			e107::getMessage()->addWarning(e107::getParser()->lanVars('LAN_UI_FILE_DELETED_FAILED', $provider));
		}
	}

	/**
	 * @return string
	 */
	private function provider()
	{
		return $this->folder.'providers/html_import_class.php';
	}
}

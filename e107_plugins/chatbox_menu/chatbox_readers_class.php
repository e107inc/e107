<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

if(!defined('e107_INIT')) { exit; }

/**
 * Who may read the messages of the chatbox, wherever they are shown; {@see chatbox_readers.php} builds it for the current visitor.
 *
 * @internal
 */
class chatbox_readers
{
	/** @var e_db */
	private $db;

	/** @var e_db */
	private $siteDb;

	/** @var array */
	private $pref;

	/** @var string[] */
	private $ownLayouts;

	/**
	 * @param e_db $db the visitor's, which reads the menus of their language
	 * @param e_db $siteDb a handle nothing else uses, because this takes it off the visitor's language
	 * @param array $pref core preferences
	 * @param string[] $ownLayouts the layouts that a member with a theme of their own looks at
	 */
	public function __construct($db, $siteDb, array $pref, array $ownLayouts)
	{
		$siteDb->mySQLlanguage = '';

		$this->db = $db;
		$this->siteDb = $siteDb;
		$this->pref = $pref;
		$this->ownLayouts = $ownLayouts;
	}

	/**
	 * Whoever the class of an active chatbox menu lets see it may read. While no menu is active, the entry the Menu Manager keeps for it decides.
	 *
	 * @return bool whether the visitor may read
	 */
	public function canRead()
	{
		$rows = $this->rowsOf($this->db);
		$menus = $this->active($rows);

		if(!$menus)
		{
			$siteRows = $this->rowsOf($this->siteDb);
			$menus = $this->active($siteRows) ?: $this->entry($rows) ?: $this->entry($siteRows);
		}

		foreach($menus as $row)
		{
			if(empty($row['menu_class']) || check_class($row['menu_class']))
			{
				return true;
			}
		}

		return !$menus;
	}

	/**
	 * @return bool whether the visitor may open the page with all messages, which the moderators always may
	 */
	public function canOpenPage()
	{
		return $this->moderates() || $this->canRead();
	}

	/**
	 * @return bool whether the visitor may block and delete messages
	 */
	public function moderates()
	{
		return check_class(varset($this->pref['cb_mod'], e_UC_ADMIN));
	}

	/**
	 * @param array[] $rows
	 * @return array[] those in an area of a layout that the site's theme has, or the visitor's own
	 */
	private function active(array $rows)
	{
		$layouts = $this->layouts();

		return array_filter($rows, function($row) use ($layouts)
		{
			return $row['menu_location'] > 0 && in_array(strtolower($row['menu_layout']), $layouts, true);
		});
	}

	/**
	 * @param array[] $rows
	 * @return array[] the one the Menu Manager keeps for a menu that is in no area, if there is one
	 */
	private function entry(array $rows)
	{
		return array_slice(array_filter($rows, function($row)
		{
			return (int) $row['menu_location'] === 0;
		}), 0, 1);
	}

	/**
	 * @return string[] in lower case, and as the menus table has them: '' for the site's default layout
	 */
	private function layouts()
	{
		$ofSite = (array) varset($this->pref['sitetheme_layouts']) + (array) varset($this->pref['sitetheme_custompages']);
		$names = array_map('strtolower', array_merge(array_keys($ofSite), $this->ownLayouts));

		return array_merge(array(''), array_diff($names, array(strtolower(varset($this->pref['sitetheme_deflayout'], '')))));
	}

	/**
	 * @param e_db $db
	 * @return array[] every row of the chatbox menu, oldest first
	 */
	private function rowsOf($db)
	{
		return $db->createQueryBuilder()
			->select('menu_class', 'menu_location', 'menu_layout')->from('menus')
			->where('menu_name', 'chatbox_menu')
			->orderBy('menu_id')->fetchAll();
	}
}

<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\Http;

/**
 * The addresses e107 writes for a news item, a news category, a custom page, a chapter and a book, whatever address the request spelled.
 */
final class ItemAddress
{
	/**
	 * @param 'news'|'page' $module
	 * @param string $query what the module's script would read as e_QUERY
	 * @param string $folder the web path that addresses start with
	 * @return string|null the item's decoded path from that folder, '' when there is no such item, null when the query names no single one
	 */
	public static function ofModule($module, $query, $folder)
	{
		$item = $module === 'news' ? self::news($query) : self::page($query);

		if(!$item)
		{
			return $item === null ? null : '';
		}

		list($url) = explode('?', \e107::getUrl()->create($item[0], $item[1]));

		return (string) ServedPage::pathBelow($url, $folder);
	}

	/**
	 * @param string $query
	 * @return array|null a route and a row for {@see \eUrl::create()}, empty when there is no such row, null when the query names no single item
	 */
	private static function news($query)
	{
		list($action, $id) = explode('.', $query.'.');

		if($action === 'list' || $action === 'cat')
		{
			$category = self::row('news_category', 'category_id', $id);

			return $category ? array($action === 'cat' ? 'news/list/short' : 'news/list/category', $category) : array();
		}

		if($action !== 'extend' && $action !== 'item')
		{
			return null;
		}

		$news = self::row('news', 'news_id', $id);

		return $news ? array('news/view/item', $news + self::row('news_category', 'category_id', $news['news_category'])) : array();
	}

	/**
	 * @param string $query
	 * @return array|null a route and a row for {@see \eUrl::create()}, empty when there is no such row, null when the query names no single item
	 */
	private static function page($query)
	{
		if($query === '')
		{
			return null;
		}

		$type = substr($query, 0, 3);
		list($id) = explode('.', in_array($type, array('bk=', 'ch=', 'id='), true) ? (string) substr($query, 3) : $query);

		if($type === 'bk=' || $type === 'ch=')
		{
			$chapter = self::row('page_chapters', 'chapter_id', $id);

			return $chapter ? array($type === 'bk=' ? 'page/book/index' : 'page/chapter/index', \pageHelper::addSefFields($chapter, 'chapter_parent')) : array();
		}

		$page = self::row('page', 'page_id', $id);

		return $page ? array(empty($page['page_chapter']) ? 'page/view/other' : 'page/view/index', \pageHelper::addSefFields($page)) : array();
	}

	/**
	 * @param string $table
	 * @param string $key
	 * @param int|string $id as the module's script takes it, which reads a number at its beginning
	 * @return array empty when there is no such row
	 */
	private static function row($table, $key, $id)
	{
		$row = \e107::getDb('url')->createQueryBuilder()->select('*')->from($table)->where($key, (int) $id)->fetchRow();

		return $row ? $row : array();
	}
}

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
 * The addresses e107 writes for a news item, a news category, a custom page, a chapter, a book, a forum board and a topic.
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
	 * @param string $script the name of the forum's script that runs
	 * @param array $variables what the script reads as $_GET
	 * @return string|null the path of the board, the topic, the list of boards or the page posts are written on, from the site's folder, '' when there is no such board or topic, null when the script shows none of them
	 */
	public static function ofForum($script, array $variables)
	{
		if($script === 'forum_post.php')
		{
			return (string) \e107::url('forum', 'post', array(), array('mode' => 'raw'));
		}

		if($script === 'forum.php' && isset($variables['f']) && !in_array($variables['f'], array('mfar', 'rules', 'track'), true))
		{
			return (string) \e107::url('forum', 'index', array(), array('mode' => 'raw'));
		}

		if($script === 'forum_viewforum.php')
		{
			$board = isset($variables['sef']) && is_string($variables['sef']) ? self::row('forum', 'forum_sef', $variables['sef']) : array();

			return $board ? (string) \e107::url('forum', 'forum', $board, array('mode' => 'raw')) : '';
		}

		if($script !== 'forum_viewtopic.php')
		{
			return null;
		}

		$id = isset($variables['id']) ? (int) $variables['id'] : 0;
		$isPostLink = !isset($variables['last']) && isset($variables['f']) && is_string($variables['f']) && trim($variables['f']) === 'post';

		if($isPostLink || isset($variables['dl']))
		{
			$post = self::row('forum_post', 'post_id', $id);
			$id = $post ? (int) $post['post_thread'] : 0;
		}

		$topic = self::row('forum_thread', 'thread_id', $id);
		$board = $topic ? self::row('forum', 'forum_id', (int) $topic['thread_forum_id']) : array();

		return $board ? (string) \e107::url('forum', 'topic', $topic + $board + array('thread_sef' => \eHelper::title2sef($topic['thread_name'], 'dashl')), array('mode' => 'raw')) : '';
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
			$category = self::row('news_category', 'category_id', (int) $id);

			return $category ? array($action === 'cat' ? 'news/list/short' : 'news/list/category', $category) : array();
		}

		if($action !== 'extend' && $action !== 'item')
		{
			return null;
		}

		$news = self::row('news', 'news_id', (int) $id);

		return $news ? array('news/view/item', $news + self::row('news_category', 'category_id', (int) $news['news_category'])) : array();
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
			$chapter = self::row('page_chapters', 'chapter_id', (int) $id);

			return $chapter ? array($type === 'bk=' ? 'page/book/index' : 'page/chapter/index', \pageHelper::addSefFields($chapter, 'chapter_parent')) : array();
		}

		$page = self::row('page', 'page_id', (int) $id);

		return $page ? array(empty($page['page_chapter']) ? 'page/view/other' : 'page/view/index', \pageHelper::addSefFields($page)) : array();
	}

	/**
	 * @param string $table
	 * @param string $key
	 * @param int|string $value
	 * @return array the first such row, empty when there is none
	 */
	private static function row($table, $key, $value)
	{
		$row = \e107::getDb('url')->createQueryBuilder()->select('*')->from($table)->where($key, $value)->setMaxResults(1)->fetchRow();

		return $row ? $row : array();
	}
}

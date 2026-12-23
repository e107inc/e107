<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2013 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
*/

use e107\Database\QueryBuilder;

if (!defined('e107_INIT')) { exit; }

class page_sitelink // include plugin-folder in the name.
{
	private $chapterName = array();
	
	function __construct()
	{
		
	}


	public function config()
	{	
		$links = array();
		$sql = e107::getDb();
		
		$links[] = array(
			'name'			=> "All Books",
			'function'		=> "bookNav",
			'description' 	=> "A list of all books"
		);

		$links[] = array(
			'name'			=> "All Books &amp; chapters",
			'function'		=> "bookNavChapters",
			'description' 	=> "A list of all books and their chapters"
		);

		$links[] = array(
			'name'			=> "All Books, Chapters &amp; Pages",
			'function'		=> "bookNavChaptersPages",
			'description' 	=> "A list of all books, chapters and pages"
		);

		$books = $sql->createQueryBuilder()
			->select('*')->from('page_chapters')
			->where('chapter_parent', 0)
			->orderBy('chapter_order', 'ASC')
			->fetchAll();

		foreach($books as $row)
		{
			$links[] = array(
				'name'			=> "All Chapters from ".$row['chapter_name'],
				'function'		=> "chapterNav",
				'parm'			=> $row['chapter_id'],
				'description' 	=> "A list of all chapters from the book ".$row['chapter_name']
			);

			$links[] = array(
				'name'			=> "All Chapters &amp; Pages from ".$row['chapter_name'],
				'function'		=> "chapterNavPages",
				'parm'			=> $row['chapter_id'],
				'description' 	=> "A list of all chapters and pages from the book ".$row['chapter_name']
			);
		}

		$chaps = $sql->createQueryBuilder()
			->select('*')->from('page_chapters')
			->where('chapter_parent', '!=', 0)
			->orderBy('chapter_order', 'ASC')
			->fetchAll();

		foreach($chaps as $row)
		{
			$links[] = array(
				'name'			=> "All Pages from ".$row['chapter_name'],
				'function'		=> "pagesFromChapter",
				'parm'			=> $row['chapter_id'],
				'description' 	=> "A list of all pages from the chapter ".$row['chapter_name']
			);
		}
			
		$links[] = array(
			'name'			=> "All Pages",
			'function'		=> "pageList",
			'parm'			=> "",
			'description' 	=> "A list of all pages"
		);	
		
		return $links;
	}
	
	/**
	 * Return a tree of all books
	 */
	public function bookNav($book=0)
	{
		$parm = array('book'=>$book, 'chapters'=>false, 'pages'=>false);
		return $this->pageNav($parm);
	}

	/**
	 * Return a tree of all books and their chapters.
	 */
	public function bookNavChapters($book=0)
	{
		$parm = array('book'=>$book, 'chapters'=>true, 'pages'=>false);
		return $this->pageNav($parm);
	}

	/**
	 * Return a tree of all books, their chapters and pages.
	 */
	public function bookNavChaptersPages($book=0)
	{
		$parm = array('book'=>$book, 'chapters'=>true, 'pages'=>true);
		return $this->pageNav($parm);
	}


	/**
	 * Return a list of all chapters from a sepcific book.
	 * @param $id
	 * @return array|void
	 */
	public function chapterNavPages($id)
	{
		return $this->chapterNav($id, true);
	}

	public function pagesFromChapter($id)
	{
		return $this->pageList($id);
	}


	public function pageList($parm)
	{
		$sql = e107::getDb();
		$arr = array();


		$qb = $sql->createQueryBuilder();
		$qb->select('*')->from('page')
			->where(\e107\Userclass\Membership::current()->predicate('page_class'));

		if(!empty($parm))
		{
			$qb->where('page_chapter', (int) $parm);
		}

		$pages = $qb->orderBy('page_order', 'ASC')->fetchAll();

		foreach($pages as $row)
		{
			$arr[]  = $this->pageArray($row);
		}

		return $arr;

	}

	private function pageArray($row,$options=array())
	{

		$name = varset($options['name']);

		if(($name === 'page_metatitle' || ($name === 'menu_title' && check_class($row['menu_class']))) && !empty($row[$name]))
		{
			$link_name = $row[$name];
		}
		else
		{
			$link_name = !empty($row['page_title']) ? $row['page_title'] : 'No title';   // FIXME lan
		}

		$route = !empty($row['page_chapter']) ? 'page/view/index' : 'page/view/other';

		$row    = pageHelper::addSefFields($row);

		return array(
				'link_id'			=> $row['page_id'],
				'link_name'			=> e107::getParser()->storedHtmlWithoutScript($link_name, false),
				'link_url'			=> e107::getUrl()->create($route, $row, array('allow' => 'page_sef,page_title,page_id,chapter_sef,book_sef')),
				'link_description'	=> '',
				'link_button'		=> (!empty($options['icon']) && $options['icon'] === 'menu_image') ? $row['menu_image'] : '',
				'link_category'		=> '',
				'link_order'		=> $row['page_order'],
				'link_parent'		=> $row['page_chapter'],
				'link_open'			=> '',
				'link_class'		=> intval($row['page_class']),
				'link_active'		=> (isset($options['cpage']) && $row['page_id'] == $options['cpage']),
				'link_identifier'	=> 'page-nav-'.intval($row['page_id']) // used for css id.

			);


	}

	/**
	 * Return a list of all chapters from a sepcific book. 
	 */
	public function chapterNav($book, $loadPages=false)
	{
		$sql = e107::getDb();
		$tp = e107::getParser();

		$data = $sql->createQueryBuilder()
			->select('*')->from('page_chapters')
			->where('chapter_parent', (int) $book)
			->where(\e107\Userclass\Membership::current()->predicate('chapter_visibility'))
			->orderBy('chapter_order', 'ASC')
			->fetchAll();

		if($data)
		{
			$chapters = array();
			$ids = array();

			foreach($data as $row)
			{
				$ids[] = $row['chapter_id'];
				$id = $row['chapter_id'];

				$sef = pageHelper::addSefFields($row, 'chapter_id');

				$chapters[$id] = array(
					'link_name'			=> $tp->toHTML($row['chapter_name'],'','TITLE'),
					'link_url'			=> e107::getUrl()->create('page/chapter/index', $sef), // 'page.php?ch='.$row['chapter_id'],
					'link_description'	=> '',
					'link_button'		=> $row['chapter_icon'],
					'link_category'		=> '',
					'link_order'		=> '',
					'link_parent'		=> $row['chapter_parent'],
					'link_open'			=> '',
					'link_class'		=> 0,
					'link_sub'          => array(),
					'link_identifier'	=> 'page-nav-'.intval($row['chapter_id']) // used for css id. 
				);

			}

			if($loadPages === true)
			{
				$pages = $sql->createQueryBuilder()
					->select('*')->from('page')
					->where('page_title', '!=', '')
					->whereIn('page_chapter', $ids)
					->where(\e107\Userclass\Membership::current()->predicate('page_class'))
					->orderBy('page_order')
					->fetchAll();
				foreach($pages as $row)
				{
					$chap = $row['page_chapter'];
					$chapters[$chap]['link_sub'][] = $this->pageArray($row);
				}

			//	e107::getDebug()->log($pages);
			}




			
			return $chapters;
			
		}
	}

	/**
	 * @param $parm
	 * @param bool $useTitle - when set to true, will return a title if found. - ie. for use in page navigation menu.
	 * @return array|null
	 */
	function pageNav($parm=null, $useTitle = false)
	{
		$frm = e107::getForm();
		$options = array();

		if(!empty($parm))
		{
			if(is_string($parm))
			{
				parse_str($parm,$options);
			}
			elseif(is_array($parm))
			{
				$options = $parm;
			}
		}

		$sql 		= e107::getDb();
		$sublinks 	= array();
		$arr 		= array();	

		// map current when in auto mode
		if(!empty($options['auto']))
		{
			// current book found, top book not set
			if(!empty($options['cbook']) && empty($options['book']))
			{
				$options['book'] = $options['cbook'];
			}
			
			// current chapter found, top chapter not set
			if(!empty($options['cchapter']) && empty($options['chapter']))
			{
				$options['chapter'] = $options['cchapter'];
			}
			
			// current chapter found, top chapter not set
			if(!empty($options['cpage']) && empty($options['page']))
			{
				$options['page'] = $options['cpage'];
			}
		}
		
		// find the chapter if required
		if(!empty($options['page']) && empty($options['chapter']))
		{
			$options['chapter'] = $sql->createQueryBuilder()
				->select('page_chapter')->from('page')
				->where('page_id', (int) $options['page'])
				->fetchOne();
		}	

		$qb = $sql->createQueryBuilder();
		$qb->select('*')->from('page');

		if(vartrue($options['chapter']))
		{
			$qb->where('page_title', '!=', '')
				->where('page_chapter', (int) $options['chapter']);
		}
		elseif(vartrue($options['book']))
		{
			$book = (int) $options['book'];
			$qb->where('page_title', '!=', '')
				->whereIn('page_chapter', function(QueryBuilder $sub) use ($book)
				{
					$sub->select('chapter_id')->from('page_chapters')
						->where('chapter_parent', $book);
				});
		}

		$qb->where(\e107\Userclass\Membership::current()->predicate('page_class'))
			->orderBy('page_order');

		$data 		= $qb->fetchAll();
		$_pdata 	= array();
/*
		if(empty($data))
		{
			e107::getDebug()->log($query);
			e107::getDebug()->dump($data);
		}
*/

		foreach($data as $row)
		{
			$pid = $row['page_chapter'];
			$row = pageHelper::addSefFields($row);
			$sublinks[$pid][] = $_pdata[] = $this->pageArray($row,$options);
		}

		$useBookFilter = false;

		if(!empty($options['chapter']))
		{
			$title = $this->visibleChapterName($options['chapter']);
			$outArray 	= array();

			if(!$title)
			{
				return e107::getNav()->compile($_pdata, $outArray, $options['chapter']);
			}

			return array('title' => $title, 'body' => e107::getNav()->compile($_pdata, $outArray, $options['chapter']));
		}

		$parent = 0;
		$title = false;

		if(!empty($options['book']) || varset($options['chapters']) === false)
		{
			$useBookFilter = true;
			if($useTitle && !empty($row['book_id']))
			{
				$title = $this->visibleChapterName($row['book_id']);
			}
		}

		$qb = $sql->createQueryBuilder();
		$qb->select('*')->from('page_chapters');

		if($useBookFilter)
		{
			$qb->where('chapter_parent', (int) $options['book']);
		}

		$qb->where(\e107\Userclass\Membership::current()->predicate('chapter_visibility'));

		$books = $qb->orderBy('chapter_order', 'ASC')->fetchAll();
		foreach($books as $row)
		{
		//	$row['book_sef'] = $this->getSef($row['chapter_parent']);
			$row = pageHelper::addSefFields($row,'chapter_parent');
			
			if(empty($row['chapter_sef']))
			{
				$row['chapter_sef'] = '--sef-not-assigned--';
			}

			$arr[] = array(
				'link_id'			=> $row['chapter_id'],
				'link_name'			=> e107::getParser()->storedHtmlWithoutScript($row['chapter_name'], false),
				'link_url'			=> ($row['chapter_parent'] == 0) ? e107::getUrl()->create('page/book/index', $row) : e107::getUrl()->create('page/chapter/index', $row), // ,'page.php?bk='.$row['chapter_id'] : 'page.php?ch='.$row['chapter_id'], 
				'link_description'	=> '',
				'link_button'		=> $row['chapter_icon'],
				'link_category'		=> '',
				'link_order'		=> $row['chapter_order'],
				'link_parent'		=> $row['chapter_parent'],
				'link_open'			=> '',
				'link_class'		=> 0, 
				'link_sub'			=> ((!empty($options['chapters']) && !empty($options['pages'])) && empty($options['auto'])) ? varset($sublinks[$row['chapter_id']]) : false,
				'link_active'		=> $row['chapter_parent'] == 0 ? isset($options['cbook']) && $options['cbook'] == $row['chapter_id'] : isset($options['cchapter']) && $options['cchapter'] == $row['chapter_id'],
				'link_identifier'	=> 'page-nav-'.intval($row['chapter_id']) // used for css id. 
			);
			
		}

		$outArray 	= array();
		$parent = !empty($options['book']) ? (int) $options['book'] : 0;

		$ret =  e107::getNav()->compile($arr, $outArray, $parent);

		if(!$title) return $ret;
		return array('title' => $title, 'body' => $ret);
	}

	/**
	 * @param int $id chapter_id of a book or chapter
	 * @return string|null its name, or null when the visitor may not see it
	 */
	private function visibleChapterName($id)
	{
		return e107::getDb()->createQueryBuilder()
			->select('chapter_name')->from('page_chapters')
			->where('chapter_id', (int) $id)
			->where(\e107\Userclass\Membership::current()->predicate('chapter_visibility'))
			->fetchOne();
	}
}

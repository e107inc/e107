<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The news source the featurebox can draw on gives each item with its image.
 */
class NewsFeatureboxTest extends \Codeception\Test\Unit
{
	use \Test\NewsRows;

	protected function _after()
	{
		$this->removeNewsItems();
	}

	public function testEachItemComesWithTheImageNewsImageShows()
	{
		$marker = uniqid('NewsFeatureboxTest', false);
		$this->haveNewsItem($marker.'-pictured', array('news_render_type' => '5', 'news_thumbnail' => 'abc.youtube,{e_MEDIA_IMAGE}2026-01/pic.jpg', 'news_datestamp' => time() + 3600));
		$this->haveNewsItem($marker.'-bare', array('news_render_type' => '5', 'news_thumbnail' => '', 'news_datestamp' => time() + 3601));

		require_once(e_PLUGIN.'news/e_featurebox.php');
		$source = new news_featurebox();
		$images = array_column((array) $source->process(), 'image', 'title');

		$this->assertSame('{e_MEDIA_IMAGE}2026-01/pic.jpg', $images[$marker.'-pictured']);
		$this->assertSame('', $images[$marker.'-bare']);
	}

	public function testTheNewsShortcodesKeepTheItemTheyHeldBefore()
	{
		$this->haveNewsItem(uniqid('NewsFeatureboxTest', false), array('news_render_type' => '5', 'news_datestamp' => time() + 3600));
		$news = e107::getScBatch('news');
		$shown = $news->getScVar('news_item');
		$news->setScVar('news_item', array('news_id' => 0, 'news_title' => 'the item a news template is rendering'));

		try
		{
			require_once(e_PLUGIN.'news/e_featurebox.php');
			$source = new news_featurebox();
			$source->process();

			$this->assertSame(array('news_id' => 0, 'news_title' => 'the item a news template is rendering'), $news->getScVar('news_item'));
		}
		finally
		{
			$news->setScVar('news_item', $shown);
		}
	}
}

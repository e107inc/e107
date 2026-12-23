<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The news form saves an item as the page shows it, also when it is sent before the rich-text editor runs.
 */
class newspostEditorBoxTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\LaterColumns;
	use \Test\NewsRows;
	use \Test\ScriptClassPages;

	/** A text as somebody without the script class stored it; its title is one value. */
	const STORED = '<p title=&quot;one data-x=1 two&quot; class=&quot;lead&quot;>a &quot;b&quot;</p>';

	/** The site has the rich-text editor on, and the main admin may post script. */
	const PREFS = "e107::getConfig()->setPref(array('wysiwyg' => true, 'wysiwyg_list' => array('tinymce4' => 'TinyMce4'), 'post_html' => e_UC_MAINADMIN, 'post_script' => e_UC_MAINADMIN)); ";

	protected function _before()
	{
		$this->haveLaterColumns('news', array('news_meta_title' => "varchar(255) NOT NULL default ''", 'news_modified' => "int(10) unsigned NOT NULL default '0'"));
	}

	protected function _after()
	{
		$this->removeNewsItems();
		$this->dropLaterColumns();
	}

	public function testANewsItemSentAsItsBoxStandsKeepsItsText()
	{
		$id = $this->haveNewsItem('newspostEditorBoxTest', array('news_body' => self::STORED));
		$page = $this->openAsScriptClass(e_UC_MAINADMIN, 'e107_admin/newspost.php', 'mode=main&action=edit&id='.$id, array(), self::PREFS);

		self::assertSame(1, preg_match("#<textarea name='news_body'([^>]*)>(.*?)</textarea>#s", $page, $box), $page);
		self::assertStringContainsString('e-wysiwyg', $box[1]);

		$typed = html_entity_decode($box[2], ENT_QUOTES, 'UTF-8');
		self::assertSame('<p title="one data-x=1 two" class="lead">a "b"</p>', $typed);

		$this->openAsScriptClass(e_UC_MAINADMIN, 'e107_admin/newspost.php', 'mode=main&action=edit&id='.$id, array(
			'etrigger_submit'  => $id,
			'news_id'          => $id,
			'news_title'       => 'newspostEditorBoxTest',
			'news_sef'         => 'newspost-editor-box',
			'news_body'        => $typed,
			'news_category'    => 1,
			'news_author'      => '1#admin',
			'news_class'       => e_UC_PUBLIC,
			'news_render_type' => array(0),
		), self::PREFS);

		self::assertSame(self::STORED, str_replace('&#61;', '=', (string) e107::getDb()->retrieve('news', 'news_body', 'news_id='.$id)));
	}
}

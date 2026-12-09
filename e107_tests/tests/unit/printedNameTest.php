<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A name or a short description as {@see e_parse::toDB()} stored it, where a page prints it from the row: a user class's, and any name in an option.
 */
class printedNameTest extends \Codeception\Test\Unit
{
	use \Test\HtmlAttributes;
	use \Test\PageXPath;
	use \Test\Locales;

	const PICTURE = 'k7n <img src=&quot;/tea.png&quot; title=&quot;x onload=go() y&quot;>';

	const UNFINISHED = 'k7n <b title=&quot;x';

	const CLASS_ID = 77;

	protected function _before()
	{
		e107::coreLan('userclass2', true);
	}

	/**
	 * @return array
	 */
	public function namesAsText()
	{
		return array(
			'text'                    => array('Tea', 'Tea'),
			'entities'                => array('Tom&#039;s &quot;5 &lt; 6&quot; &amp; more', 'Tom&#039;s &quot;5 &lt; 6&quot; &amp; more'),
			'spaces before it'        => array('&nbsp;&nbsp;--&gt;Tea', '&nbsp;&nbsp;--&gt;Tea'),
			'bbcode and an emoticon'  => array('[b]Tea[/b] :)', '[b]Tea[/b] :)'),
			'signs that begin no tag' => array('Tea < 3 cups, <5 minutes', 'Tea &lt; 3 cups, &lt;5 minutes'),
			'tags'                    => array('<b>Black</b> &amp; <i>green</i>', 'Black &amp; green'),
			'a picture'               => array(self::PICTURE, 'k7n '),
			'a tag without an end'    => array(self::UNFINISHED, 'k7n &lt;b title=&quot;x'),
			'no text'                 => array(null, null),
		);
	}

	/**
	 * @dataProvider namesAsText
	 * @param string|null $stored
	 * @param string|null $text
	 */
	public function testANameInAnOptionIsItsText($stored, $text)
	{
		self::assertSame($text, e107::getParser()->storedTextWithoutTags($stored));
		self::assertSame($text, e107::getParser()->storedTextWithoutTags($text));
	}

	/**
	 * @return array
	 */
	public function ordinaryNames()
	{
		return array(
			'text'     => array('Tea', 'For drinkers'),
			'entities' => array('Tom&#039;s &quot;tea&quot; &amp; more', '5 &lt; 6'),
			'a sign'   => array('Tea < 3', 'Less < more'),
			'tags'     => array('<b>Tea</b>', '<i>For</i> <span class=big>drinkers</span>'),
			'a colour' => array('<span style=&quot;color:green&quot;>Tea</span>', '<span class=&#039;big&#039; title=&quot;Tea&quot;>drinkers</span>'),
		);
	}

	/**
	 * @dataProvider ordinaryNames
	 * @param string $name
	 * @param string $description
	 */
	public function testAnOrdinaryClassIsNamedAsItIsStored($name, $description)
	{
		$uc = $this->classNamed($name, $description);

		self::assertSame($name, $uc->getName(self::CLASS_ID));
		self::assertSame(str_replace('[x]', $name, UC_LAN_INVERT), $uc->getName(-self::CLASS_ID));
		self::assertSame($description, $uc->getDescription(self::CLASS_ID));
		self::assertStringContainsString('>'.$name.'  ('.$description.')<', $uc->checkbox_desc('k7n', self::CLASS_ID, '', 0));
		self::assertStringContainsString('>'.$name.'<', $uc->checkbox('k7n', self::CLASS_ID, '', 0));
		self::assertStringContainsString('>'.$name.'</a>', $uc->show_graphical_tree());
	}

	public function testAClassNameWithATagInCapitalsIsNamedTheSameWhateverTheLocale()
	{
		$uc = $this->classNamed('k7n <I title=&quot;a b&quot;>c</I>', 'd <I title=&quot;e f&quot;>g</I>');
		$expected = $this->printedBy($uc);
		$restore = $this->withTurkishLocale(LC_CTYPE);

		try
		{
			$shown = $this->printedBy($uc);
		}
		finally
		{
			$restore();
		}

		self::assertSame($expected, $shown);
	}

	public function testAClassKeepsItsColourWhereverItIsNamed()
	{
		$uc = $this->classNamed('<span style=&quot;color: green&quot;>Tea</span>', '<i title=&quot;Tea &amp;gt; milk&quot;>drink</i>');
		$tp = e107::getParser();

		self::assertSame(array('color: green'), $this->attributesOf($tp->toHTML($uc->getName(self::CLASS_ID), false, 'defs'), '//span/@style'));
		self::assertSame(array('Tea &gt; milk'), $this->attributesOf($tp->toHTML($uc->getDescription(self::CLASS_ID), false, 'defs'), '//i/@title'));
	}

	/**
	 * @return array
	 */
	public function namesWithMore()
	{
		return array(
			'a picture'               => array(self::PICTURE),
			'a tag without an end'    => array(self::UNFINISHED),
			'a tag cut in its values' => array('k7n <b title=&quot;x onload=go() y'),
			'a comment'               => array('k7n <!-- &quot;<b -->'),
			'quotes in a comment'     => array('k7n <!-- <b &quot; --> &quot;>'),
			'quotes in quotes'        => array('k7n <b title=&quot;x &amp;quot; onload=go() y&quot;>z</b>'),
			'plain quotes'            => array('k7n" onload="go()\' onload=\'go()'),
			'an equals sign'          => array('k7n &amp;other=onload%3Dgo()'),
		);
	}

	/**
	 * @dataProvider namesWithMore
	 * @param string $name
	 */
	public function testAClassNameStaysAName($name)
	{
		$uc = $this->classNamed($name, $name);

		foreach($this->printedBy($uc) as $by => $html)
		{
			self::assertStringContainsString('k7n', $html, $by);
			self::assertSame(array(), $this->handlersIn($html.'<u>after</u>'), $by);
			self::assertStringEndsWith('after', self::pageXPath('<div>'.$this->withoutSelect($html).'<u>after</u></div>')->evaluate('string(//div[1])'), $by);
		}

		foreach(array($uc->getName(self::CLASS_ID), $uc->getDescription(self::CLASS_ID)) as $printed)
		{
			self::assertSame(array(), $this->handlersIn("<i title='".$printed."'>t</i>"));
			self::assertSame(array(), $this->handlersIn('<i title="'.$printed.'">t</i>'));
			self::assertSame(array(), $this->handlersIn(e107::getParser()->toHTML($printed, false, 'defs')));
		}
	}

	public function testANewsItemNamesItsCategory()
	{
		$tp = e107::getParser();
		$news = e107::getScBatch('news');

		foreach(array('k7n Tom&#039;s &quot;tea&quot; &amp; <b>more</b>', 'k7n [b]tea[/b] :-)', 'LAN_NEWS_82') as $name)
		{
			$news->setScVar('news_item', array('category_name' => $name));
			self::assertSame($tp->toHTML($name, 'TITLE'), $news->sc_news_category_name());
		}

		$news->setScVar('news_item', array('category_name' => 'k7n <svg onload=go()></svg><b ontoggle=go()>tea</b>'));
		self::assertSame('k7n <b>tea</b>', $news->sc_news_category_name());
	}

	public function testTheSignupFormNamesAClassAndDescribesItWhole()
	{
		$uc = e107::getUserClass();
		$tree = $uc->class_tree;
		$uc->class_tree = $this->classNamed('<b>Tea</b> &amp; milk', 'Say &quot;tea&quot; onload=go()')->class_tree;

		try
		{
			$box = Closure::bind(function ($id) { return $this->show_signup_class($id, 1); }, e107::getScBatch('signup'), 'signup_shortcodes');
			$html = $box(self::CLASS_ID);
		}
		finally
		{
			$uc->class_tree = $tree;
		}

		self::assertStringContainsString('<b>Tea</b> &amp; milk', $html);
		self::assertSame(array('Say "tea" onload=go()'), $this->attributesOf($html, '//label/@title'));
		self::assertSame(array(), $this->handlersIn($html));
	}

	/**
	 * @param string $name
	 * @param string $description
	 * @return user_class_admin a tree in which a class has that name and description
	 */
	private function classNamed($name, $description)
	{
		$uc = new user_class_admin();
		$uc->class_tree[self::CLASS_ID] = array(
			'userclass_id'          => self::CLASS_ID,
			'userclass_name'        => $name,
			'userclass_description' => $description,
			'userclass_editclass'   => e_UC_PUBLIC,
			'userclass_parent'      => e_UC_PUBLIC,
			'userclass_accum'       => (string) self::CLASS_ID,
			'userclass_visibility'  => e_UC_PUBLIC,
			'userclass_type'        => UC_TYPE_STD,
			'userclass_icon'        => '',
			'class_children'        => array(),
		);
		$uc->class_tree[e_UC_PUBLIC]['class_children'][] = self::CLASS_ID;

		return $uc;
	}

	/**
	 * @param user_class_admin $uc
	 * @return string[] what each part of the class tree prints of the class
	 */
	private function printedBy($uc)
	{
		$list = $uc->uc_required_class_list('classes');

		return array(
			'name'       => $uc->getName(self::CLASS_ID),
			'list'       => $list[self::CLASS_ID],
			'dropdown'   => $uc->uc_dropdown('k7n', '', 'classes'),
			'select'     => $uc->select('k7n', self::CLASS_ID, '', 1),
			'not in it'  => $uc->select('k7n', -self::CLASS_ID, '', 1),
			'checkbox'   => $uc->checkbox('k7n', self::CLASS_ID, '', 0),
			'boxes'      => $uc->uc_checkboxes('k7n', '', 'classes', true),
			'both'       => $uc->checkbox_desc('k7n', self::CLASS_ID, '', 0),
			'tree'       => $uc->show_graphical_tree(),
			'plain tree' => $uc->show_tree(),
		);
	}

	/**
	 * @param string $html
	 * @return array the event handlers in it, a tag in an option counted like any other
	 */
	private function handlersIn($html)
	{
		return array_values(array_diff($this->handlerAttributes($this->withoutSelect($html)), array('onclick')));
	}

	/**
	 * @param string $html
	 * @return string
	 */
	private function withoutSelect($html)
	{
		return preg_replace('#<(/?)(?:select|optgroup|option)\b#', '<$1div', $html);
	}
}

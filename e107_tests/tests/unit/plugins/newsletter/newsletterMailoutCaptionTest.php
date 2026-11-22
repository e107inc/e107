<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * @group plugins
 *
 * The newsletter recipient selector in Mailout captions each newsletter with its stored title as text.
 */
class newsletterMailoutCaptionTest extends \Test\Unit
{
	use \Test\HtmlAttributes;

	/** @var bool */
	private $created = false;

	protected function _before()
	{
		require_once(e_PLUGIN.'newsletter/e_mailout.php');

		$this->created = \Test\CoreTable::createDeclared('newsletter', e_PLUGIN.'newsletter/newsletter_sql.php');
	}

	protected function _after()
	{
		if($this->created)
		{
			\Test\CoreTable::drop('newsletter');
		}
		else
		{
			e107::getDb()->createQueryBuilder()->delete('newsletter')->where('newsletter_text', 'q7m')->execute();
		}
	}

	public function testAStoredTitleIsCaptionedAsText()
	{
		$id = $this->newsletter('Letterq7m <span title=&quot;x autofocus onfocus=letterq7m() y&quot;>S</span>');

		foreach(array($this->caption(true, ''), $this->caption(false, (string) $id)) as $caption)
		{
			$this->assertSame(array(), $this->handlerAttributes($caption), $caption);
			$this->assertSame('Letterq7m &lt;span title=&quot;x autofocus onfocus=letterq7m() y&quot;&gt;S&lt;/span&gt;', $caption);
		}
	}

	public function testAPlainTitleCaptionsAsBefore()
	{
		$this->newsletter('Plain q7m Tom&#039;s {SITENAME}');

		$this->assertSame('Plain q7m Tom&#039;s {SITENAME}', $this->caption(true, ''));
	}

	/**
	 * @param string $title as {@see e_parse::toDB()} stores it
	 * @return int the newsletter's id
	 */
	private function newsletter($title)
	{
		return (int) e107::getDb()->createQueryBuilder()->insert('newsletter')->insertGetId(array(
			'newsletter_datestamp' => time(), 'newsletter_title' => $title, 'newsletter_text' => 'q7m', 'newsletter_header' => '',
			'newsletter_footer' => '', 'newsletter_subscribers' => '', 'newsletter_parent' => 0, 'newsletter_flag' => 0, 'newsletter_issue' => '',
		));
	}

	/**
	 * @param bool $allowEdit as {@see newsletter_mailout::showSelect()} takes it
	 * @param string $selected as {@see newsletter_mailout::showSelect()} takes it
	 * @return string the caption of the newsletter this test added
	 */
	private function caption($allowEdit, $selected)
	{
		$rows = (new newsletter_mailout())->showSelect($allowEdit, $selected);

		foreach($rows as $row)
		{
			if(strpos($row['caption'], 'q7m') !== false)
			{
				return $row['caption'];
			}
		}

		$this->fail('The selector shows no newsletter this test added: '.print_r($rows, true));

		return '';
	}
}

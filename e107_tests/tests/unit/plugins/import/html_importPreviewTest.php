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
 * How the HTML importer's preview prints what the imported site's links say.
 */
class html_importPreviewTest extends \Codeception\Test\Unit
{
	/** @var html_import */
	private $import;

	protected function _before()
	{
		require_once(e_PLUGIN.'import/providers/html_import_class.php');

		$this->import = new html_import();
	}

	public function testALinksTextIsPrintedAsText()
	{
		$rows = $this->rows(array('news.html' => array('title' => '<b id=planted>News</b>', 'body' => '')));

		self::assertFalse(strpos($rows, '<b id=planted>'), 'The link text was printed as markup');
		self::assertNotFalse(strpos($rows, '&lt;b id=planted&gt;News&lt;/b&gt;'), "The link text is missing from the row:\n".$rows);
	}

	public function testALinksAddressCannotCloseTheAttributesItIsPrintedIn()
	{
		$rows = $this->rows(array("it's.html" => array('title' => 'News', 'body' => '')));

		self::assertFalse(strpos($rows, "it's.html"), 'The link address was printed with its quote intact');
		self::assertNotFalse(strpos($rows, "add__it&#039;s.html"), "The link's choice is missing from the row:\n".$rows);
	}

	/**
	 * @param array $content page name => array('title' => link text, 'body' => page text)
	 * @return string
	 */
	private function rows(array $content)
	{
		$method = new \e107\Reflection\ReflectionMethod('html_import', 'previewRows');

		return $method->invoke($this->import, $content);
	}
}

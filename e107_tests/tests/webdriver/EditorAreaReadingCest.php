<?php

/**
 * The editor areas {@see e_form::bbarea()} marks are those a browser posts back untouched that {@see e_form::untouchedEditorAreas()} finds untouched.
 */
class EditorAreaReadingCest
{
	const PROBE = 'e107_tests_editor_area_reading_probe.php';

	const TIMEOUT = 10;

	const MARKED = 'return Array.prototype.map.call(document.querySelectorAll("textarea[data-keeps-untouched=\'1\']"), function (box) { return box.name.slice(5); });';

	const DRAWN = 'return Array.prototype.map.call(document.querySelectorAll("textarea"), function (box) { return box.name.slice(5); });';

	/**
	 * @return string[] the contents of the probe a browser may read differently from PHP
	 */
	private static function unsure()
	{
		return array('x_invalid_utf8', 'x_ampersand_before_a_letter', 'x_reference_without_semicolon', 'x_name_starting_with_a_reference', 'x_numeric_c1_reference', 'x_numeric_reference_to_nothing', 'x_reference_to_a_carriage_return', 'x_end_of_text_area');
	}

	public function aMarkedEditorAreaPostsBackWhatPhpTookItToShow(\WebDriverTester $I)
	{
		$I->wantTo('see a browser post back, untouched, exactly the editor areas PHP marked');

		$I->amSignedInAs();
		$I->haveProbe(self::PROBE, self::source());
		$I->amOnProbe();
		$I->waitForElement('#send', self::TIMEOUT);

		$drawn = (array) $I->executeJS(self::DRAWN);
		$marked = (array) $I->executeJS(self::MARKED);
		$expected = array_values(array_diff($drawn, self::unsure()));

		$I->assertCount(count(\Test\EditorCorpus::fixtures()) + 34, $drawn, 'the probe draws every corpus body and thirty-four contents of its own');
		$I->assertSame(array(), array_values(array_diff(self::unsure(), $drawn)), 'every content listed as unsure is drawn');
		$I->assertSame($expected, $marked, 'an editor area is marked unless a browser may read its content differently from PHP');

		$I->click('#send');
		$I->waitForJS('return document.contentType === "text/plain";', self::TIMEOUT);
		$answer = (string) $I->executeJS(\Helper\Probe::PLAIN_TEXT);

		$I->assertStringStartsWith(\Helper\Probe::OK."\n", $answer);
		$I->assertSame($marked, json_decode((string) substr($answer, strlen(\Helper\Probe::OK)), true), 'the editor areas a browser posts back as PHP took them to show are the marked ones');
	}

	private static function source()
	{
		return <<<'PHP'
<?php
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}

$contents = array();

foreach(require __DIR__.'/e107_tests/tests/_data/editor/corpus.php' as $name => $fixture)
{
	$contents[$name] = $fixture['stored'];
}

$contents += array(
	'x_leading_line_break' => "\nfirst line\nsecond line",
	'x_two_leading_line_breaks' => "\n\nfirst line",
	'x_crlf_line_breaks' => "first line\r\nsecond line",
	'x_cr_line_breaks' => "first line\rsecond line",
	'x_trailing_line_break' => "first line\n",
	'x_nul' => "before\0after",
	'x_ampersand_before_a_space' => 'Fish & chips',
	'x_ampersand_before_a_digit' => 'R&1; A&; B&',
	'x_named_reference' => 'caf&eacute; &copy; 2026',
	'x_encoded_ampersand' => 'Fish &amp; chips',
	'x_encoded_twice' => 'Fish &amp;amp; chips &amp;lt; &amp;copy',
	'x_markup_characters' => 'a < b > c',
	'x_stored_quotes' => 'It&#039;s &quot;so&quot;',
	'x_dollar_and_backslash' => 'cost &#036;5 a&#092;b',
	'x_percent' => 'rate 100%, q=a%20b%2Fc %3Cb%3E %27',
	'x_plus' => 'a+b',
	'x_image_address' => '[img]../e107_images/logo.png[/img]',
	'x_html_named_reference' => '[html]<p>caf&eacute; &amp; &copy; &nbsp;x</p>[/html]',
	'x_html_numeric_reference' => '[html]<p>&#169; &#x41; &#X41; &#39;</p>[/html]',
	'x_html_stored_quotes' => '[html]<p class=&quot;a&quot;>It&#039;s a&#092;b</p>[/html]',
	'x_html_encoded_twice' => '[html]<p>&amp;lt;b&amp;gt; &amp;quot;q&amp;quot; &amp;amp;</p>[/html]',
	'x_html_percent' => '[html]<p><a href=&quot;x.php?q=a%20b%2Fc&quot;>l</a> 100% %3Cb%3E</p>[/html]',
	'x_html5_reference' => 'a &hellip; b &apos; c &check; d',
	'x_reference_to_a_line_feed' => '&#10;a&#10;b',
	'x_html_after_leading_line_break' => "\n[html]<p>x</p>[/html]",
	'x_start_of_another_element' => 'a </text b <textarea> c',
	'x_invalid_utf8' => "[html]<p>caf\xE9</p>[/html]",
	'x_ampersand_before_a_letter' => 'AT&T',
	'x_reference_without_semicolon' => '&copy 2026 &#65 b',
	'x_name_starting_with_a_reference' => 'a &ampx; b &notit; c',
	'x_numeric_c1_reference' => 'a &#128; b &#x99; c',
	'x_numeric_reference_to_nothing' => 'a &#0; b &#; c',
	'x_reference_to_a_carriage_return' => 'a&#13;b',
	'x_end_of_text_area' => 'a </TextArea> b',
);

$form = e107::getForm();
$draw = function () use ($contents, $form)
{
	$html = '';

	foreach($contents as $name => $content)
	{
		$html .= $form->bbarea('area_'.$name, $content, '', '_common', 'tiny', array('wysiwyg' => false, 'keepsUntouched' => 'stored'));
	}

	return $html;
};

if($_SERVER['REQUEST_METHOD'] === 'POST')
{
	header('Content-Type: text/plain; charset=utf-8');
	$stored = array();

	foreach($contents as $name => $content)
	{
		$stored['area_'.$name] = 'stored';
	}

	echo "PROBE_OK\n".json_encode(array_map(function ($name)
	{
		return substr($name, 5);
	}, array_keys($form->untouchedEditorAreas($_POST, $stored, $draw))));
	exit;
}

header('Content-Type: text/html; charset=utf-8');
echo "<!DOCTYPE html>\n<html><head><meta charset='utf-8'><title>probe</title></head><body><form method='post' action='".htmlspecialchars($_SERVER['REQUEST_URI'], ENT_QUOTES, 'UTF-8')."'>".$form->token().$draw()."<button type='submit' id='send'>send</button></form></body></html>";
PHP;
	}
}

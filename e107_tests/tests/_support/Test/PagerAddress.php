<?php
namespace Test;

/**
 * Request address text that {NEXTPREV}'s comma form would read as parameters of its own, and the check that it did not.
 */
final class PagerAddress
{
	/** Parameters of the keyed form, which would list forty pages of a one-page list. */
	const KEYED_PARAMETERS = '&total=40&amount=1&nonavcount=1';

	/** A path segment carrying two more fields of the comma form, which would put text from the address where the page numbers go. */
	const COMMA_PATH = '/talk,relabelled,relabelled';

	/**
	 * Looks for the label after its option tag's '>', so the page's own links, which spell the commas %2C, do not match.
	 * @param \AcceptanceTester|\PHPUnit\Framework\Assert $I
	 * @param string $source the page
	 * @return void
	 */
	public static function seePagesLabelledByNumber($I, $source)
	{
		$I->assertStringNotContainsString('>relabelled', $source,
			'the pages are labelled by number, not by text from the address');
	}
}

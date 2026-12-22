<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * {USER_EXTENDED} renders a member's stored text once, whatever type of text field holds it.
 */
class userExtendedShortcodeRichTextTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\HtmlAttributes;
	use \Test\MemberRows;

	const FIELD = 'uerichprobe';

	/** A link as the settings form stores it, with quotes in its address. */
	const LINK = '[link=//x/&#039;/autofocus/onfocus=&#039;document.title=1&#039;/]Probe link[/link]';

	/** @var int */
	private $userId;

	protected function _before()
	{
		$this->userId = $this->haveMemberNamed(self::FIELD, self::FIELD);
	}

	protected function _after()
	{
		$field = e107::getDb()->retrieve('user_extended_struct', 'user_extended_struct_id', "user_extended_struct_name = '" . self::FIELD . "'");
		e107::getUserExt()->user_extended_remove($field, self::FIELD);
		e107::getDb()->delete('user_extended', 'user_extended_id = ' . $this->userId);
		$this->dropMemberRows();
	}

	/**
	 * @dataProvider textFields
	 * @param int $type the field's type
	 */
	public function testALinkKeepsItsAddressInsideTheAttribute($type)
	{
		$printed = $this->printed($type, self::LINK);

		self::assertSame(array("//x/'/autofocus/onfocus='document.title=1'/"), $this->attributesOf($printed, '//a/@href'), $printed);
		self::assertStringContainsString('>Probe link</a>', $printed);
	}

	/**
	 * @dataProvider textFields
	 * @param int $type the field's type
	 */
	public function testOrdinaryTextReadsAsTyped($type)
	{
		$printed = $this->printed($type, '[b]Bold[/b] &quot;quoted&quot; Tom&#039;s 1 &lt; 2');

		self::assertStringContainsString('>Bold</strong>', $printed);
		self::assertSame('Bold "quoted" Tom\'s 1 < 2', trim(html_entity_decode(strip_tags($printed), ENT_QUOTES, 'UTF-8')), $printed);
	}

	/**
	 * @return array
	 */
	public function textFields()
	{
		return array(
			'rich text' => array(14),
			'text area' => array(5),
		);
	}

	/**
	 * @param int $type the field's type
	 * @param string $stored the member's value
	 * @return string what the shortcode prints for it
	 */
	private function printed($type, $stored)
	{
		$ue = e107::getUserExt();
		$ue->user_extended_add(self::FIELD, 'Probe', $type, '', '', '', 0, e_UC_PUBLIC, e_UC_PUBLIC, e_UC_MEMBER);
		self::assertNotEmpty($ue->user_extended_field_exist(self::FIELD), 'The field was not added, so nothing below can be trusted.');
		e107::getDb()->insert('user_extended', array('user_extended_id' => $this->userId, 'user_' . self::FIELD => $stored));

		$php = "\$_E107['phpunit'] = true; echo '@@', e107::getParser()->parseTemplate('{USER_EXTENDED=" . self::FIELD . ".value." . $this->userId . "}', true), '@@'; ";
		list($output) = $this->runInBootedCliDefining(self::visitor(), $php);
		$output = implode("\n", $output);

		self::assertSame(1, preg_match('/@@(.*?)@@/s', $output, $match), $output);

		return $match[1];
	}
}

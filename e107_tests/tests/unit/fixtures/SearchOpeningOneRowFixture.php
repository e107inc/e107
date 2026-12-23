<?php

/**
 * A search whose reader may open the [hide] blocks of one row's text, and those of every title.
 */
class SearchOpeningOneRowFixture extends e_search
{
	const OPEN = 7;

	protected function hideBlocksOpenSql($field)
	{
		return $field === 'probe_title' ? '(1=1)' : 'probe_id = '.self::OPEN;
	}
}

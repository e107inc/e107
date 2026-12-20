<?php

/**
 * A connection on which every query-builder read of the ban list fails, the
 * way a crashed table or a statement time limit makes a read fail, while
 * every other statement runs as it would.
 *
 * See AdminUiSearchfieldProbeFixture for why the fixture lives in its own file.
 */
class BanlistImportFailingRead extends db
{
	public function execute($sql, $params = array())
	{
		$table = preg_quote((string) $this->resolveTableName('banlist'), '/');

		if(preg_match('/^\s*SELECT\b.*\bFROM\s+`?' . $table . '`?(?:\s|$)/is', $sql))
		{
			return false;
		}

		return parent::execute($sql, $params);
	}
}

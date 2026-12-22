<?php

/**
 * Stand-in for db_verify's e_search-derived FULLTEXT indexer so tests do
 * not depend on which plugins ship a search config. It only knows the table
 * columns it is given; a language-prefixed name resolves to nothing, mirroring
 * production where no e_search config exists under lan_dutch_news.
 *
 * A named fixture in its own include (rather than an anonymous class) keeps
 * the test file parseable on PHP 5.6; see AdminUiSearchfieldProbeFixture
 * for the full rationale.
 */
class FakeFulltextIndexerFixture
{
	/** @var array table name => string[] columns with a derived index */
	private $columns;

	public function __construct(array $columns)
	{
		$this->columns = $columns;
	}

	/**
	 * @param db_verify $dbv the instance that is to derive its indexes from here
	 * @param array $columns table name => string[] columns with a derived index
	 * @return void
	 */
	public static function giveTo($dbv, array $columns)
	{
		$indexer = new \e107\Reflection\ReflectionProperty('db_verify', 'fulltextIndexer');
		$indexer->setValue($dbv, new self($columns));
	}

	public function getIndexesForTable($tableName)
	{
		$indexes = array();

		foreach(isset($this->columns[$tableName]) ? $this->columns[$tableName] : array() as $column)
		{
			$name = 'ft_'.$tableName.'_'.$column;
			$indexes[$name] = array('type' => 'FULLTEXT', 'keyname' => $column, 'field' => $name);
		}

		return $indexes;
	}
}

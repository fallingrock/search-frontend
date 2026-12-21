<?php

namespace Model;

use Meilisearch\Endpoints\Indexes;

include_once __DIR__ . '/../utility.php';

abstract class CountFile {

    private static ?CountFile $terms = null;
    private static ?CountFile $links = null;

    public readonly string $file;

    protected function __construct(string $file) {
        $this->file = $file;
    }

    public function format(string $data): string {
        return $data;
    }

    public abstract function itemType(): string;

    public abstract function link(string $data);

    public static function TERMS(): CountFile {

        return self::$terms ??= new class(SEARCH_TERM_COUNT) extends CountFile {
            public function itemType(): string {
                return "searches";
            }

            public function link(string $data): string {
                $query = http_build_query([
                                              PARM_LISTNAME => LISTNAME_ALL,
                                              PARM_QUERY => $data,
                                              PARM_SOURCE => ClickSource::CLOUD->value,
                                          ]);

                return "results.php?$query";
            }
        };
    }

    public static function LINKS(): CountFile {
        return self::$links ??= new class(LINK_COUNT) extends CountFile {
            private Indexes $index;

            protected function __construct(string $file) {
                parent::__construct($file);

                $config = Config::load();
//                $_ENV['MEILISEARCH_KEY'] = $config->getString('ADMIN_KEY');

                $this->index = getListIndex($config->getString('ADMIN_KEY'));
            }

            public function format(string $data): string {
                $docId = str_replace("/", "_", $data);
                $docId = str_replace(".html", "", $docId);
                $docId = str_replace("msg", "", $docId);

                $doc = $this->index->getDocument($docId);
                return $doc[FIELD_SUBJECT];
            }

            public function itemType(): string {
                return 'clicks';
            }

            public function link(string $data): string {
                return ARCHIVE_BASE . $data;
            }
        };
    }
}

<?php

namespace Model;

use JsonException;
use Meilisearch\Endpoints\Indexes;
use RuntimeException;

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

    /**
     * Increments the count for a normalized term in the JSON file.
     *
     * @param string $term The term to count.
     * @throws RuntimeException If file operations fail.
     */
    public function update(string $term): void {
        $term = mb_strtolower(trim($term), 'UTF-8');

        if (mb_strlen($term, 'UTF-8') < 2) {
            return;
        }

        $fp = fopen($this->file, 'c+');

        if ($fp === false) {
            throw new RuntimeException("Unable to open $this->file");
        }

        try {
            if (!flock($fp, LOCK_EX)) {
                throw new RuntimeException("Unable to lock $this->file");
            }

            $raw = stream_get_contents($fp);

            if ($raw === false) {
                throw new RuntimeException("Unable to read $this->file");
            }

            $terms = $raw === ''
                ? []
                : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

            if (!is_array($terms)) {
                throw new RuntimeException("Invalid term data in $this->file");
            }

            $terms[$term] = ($terms[$term] ?? 0) + 1;

            ksort($terms);

            $encoded = json_encode(
                $terms,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            );

            if (!rewind($fp) || !ftruncate($fp, 0)) {
                throw new RuntimeException("Unable to reset $this->file");
            }

            if (fwrite($fp, $encoded) !== strlen($encoded) || !fflush($fp)) {
                throw new RuntimeException("Unable to write $this->file");
            }
        } catch (JsonException $e) {
            throw new RuntimeException("Unable to encode terms in $this->file", previous: $e);
        } finally {
            fclose($fp);
        }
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

                $this->index = getListIndex($config->getString(Config::ADMIN_KEY));
            }

            public function format(string $data): string {
                $docId = str_replace("/", "_", $data)
                        |> (fn($x): string => str_replace(".html", "", $x))
                        |> (fn($x): string => str_replace("msg", "", $x));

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

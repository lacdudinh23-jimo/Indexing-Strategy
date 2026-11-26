<?php
function isbnOf($i)
{
  return str_pad((string)(($i * 48271) % 2147483647), 10, '0', STR_PAD_LEFT);
}

function mrrPriceRange($frac)
{
  return function ($n) use ($frac) {
    $min = 10000; $max = 500000;
    $w = (int)round(($max - $min) * $frac);
    $a = random_int($min, $max - $w);
    return "SELECT SQL_NO_CACHE id,title,author,price FROM books WHERE price BETWEEN $a AND " . ($a + $w);
  };
}

function prepareMemoryBooks(mysqli $db, int $n): void
{
  $db->query("DROP TABLE IF EXISTS books_mem");
  if (!$db->query("CREATE TABLE books_mem (
      id INT NOT NULL PRIMARY KEY,
      isbn VARCHAR(20) NOT NULL,
      title VARCHAR(255) NOT NULL,
      author VARCHAR(255) NOT NULL,
      genre VARCHAR(100) NOT NULL,
      year INT NOT NULL,
      price INT NOT NULL
    ) ENGINE=MEMORY")) {
    out(['error' => 'Không thể tạo bảng MEMORY: ' . $db->error], 500);
  }
  if (!$db->query("INSERT INTO books_mem (id,isbn,title,author,genre,year,price)
                   SELECT id,isbn,title,author,genre,year,price FROM books WHERE id <= $n")) {
    out(['error' => 'Không thể nạp dữ liệu vào bảng MEMORY: ' . $db->error], 500);
  }
}

function cleanupMemoryBooks(mysqli $db): void
{
  $db->query("DROP TABLE IF EXISTS books_mem");
}

function prepareHashJoinTables(mysqli $db, int $n): void
{
  $limit = min($n, 5000);
  $db->query("DROP TABLE IF EXISTS join_books_src");
  $db->query("DROP TABLE IF EXISTS join_dim_mem");
  if (!$db->query("CREATE TABLE join_books_src (
      id INT NOT NULL PRIMARY KEY,
      isbn VARCHAR(20) NOT NULL,
      title VARCHAR(255) NOT NULL,
      price INT NOT NULL
    ) ENGINE=InnoDB")) {
    out(['error' => 'Không thể tạo bảng nguồn JOIN: ' . $db->error], 500);
  }
  if (!$db->query("INSERT INTO join_books_src (id,isbn,title,price)
                   SELECT id,isbn,title,price FROM books WHERE id <= $limit")) {
    out(['error' => 'Không thể nạp dữ liệu bảng nguồn JOIN: ' . $db->error], 500);
  }
  if (!$db->query("CREATE TABLE join_dim_mem (
      isbn VARCHAR(20) NOT NULL,
      tag VARCHAR(50) NOT NULL
    ) ENGINE=MEMORY")) {
    out(['error' => 'Không thể tạo bảng băm JOIN trên RAM: ' . $db->error], 500);
  }
  if (!$db->query("INSERT INTO join_dim_mem (isbn,tag)
                   SELECT isbn,'DIM' FROM books WHERE id <= " . min($limit, 500))) {
    out(['error' => 'Không thể nạp dữ liệu bảng băm JOIN: ' . $db->error], 500);
  }
}

function cleanupHashJoinTables(mysqli $db): void
{
  $db->query("DROP TABLE IF EXISTS join_books_src");
  $db->query("DROP TABLE IF EXISTS join_dim_mem");
}

$ALGOS = [
  'btree' => [
    'label' => 'B-tree Index',
    'scenarios' => [
      'isbn' => [
        'name'       => 'Tìm theo ISBN (so sánh bằng =)',
        'index'      => 'idx_books_isbn',
        'col'        => 'isbn',
        'index_type' => 'USING BTREE',
        'query'      => fn($n) => "SELECT SQL_NO_CACHE id,title,author,price FROM books WHERE isbn='" . isbnOf(random_int(1, $n)) . "'"
      ],
      'price' => [
        'name'       => 'Tìm theo khoảng giá (BETWEEN)',
        'index'      => 'idx_books_price',
        'col'        => 'price',
        'index_type' => 'USING BTREE',
        'query'      => function ($n) {
          $a = random_int(10000, 490000);
          return "SELECT SQL_NO_CACHE id,title,price FROM books WHERE price BETWEEN $a AND " . ($a + 500);
        }
      ],
      'title' => [
        'name'       => '20 sách đầu theo tên (ORDER BY + LIMIT)',
        'index'      => 'idx_books_title',
        'col'        => 'title',
        'index_type' => 'USING BTREE',
        'query'      => fn($n) => "SELECT SQL_NO_CACHE id,title,author FROM books ORDER BY title LIMIT 20"
      ],
    ]
  ],
  'hash' => [
    'label' => 'Hash Index',
    'scenarios' => [
      'hash_isbn' => [
        'name'       => 'Tìm theo ISBN (so sánh bằng = trên MEMORY + HASH)',
        'table'      => 'books_mem',
        'index'      => 'idx_books_hash_isbn',
        'col'        => 'isbn',
        'index_type' => 'USING HASH',
        'setup'      => fn($db, $n) => prepareMemoryBooks($db, $n),
        'teardown'   => fn($db) => cleanupMemoryBooks($db),
        'query'      => fn($n) => "SELECT SQL_NO_CACHE id,title,author,price FROM books_mem WHERE isbn='" . isbnOf(random_int(1, $n)) . "'"
      ],
      'hash_year' => [
        'name'       => 'Tìm theo năm xuất bản (= trên MEMORY + HASH)',
        'table'      => 'books_mem',
        'index'      => 'idx_books_hash_year',
        'col'        => 'year',
        'index_type' => 'USING HASH',
        'setup'      => fn($db, $n) => prepareMemoryBooks($db, $n),
        'teardown'   => fn($db) => cleanupMemoryBooks($db),
        'query'      => fn($n) => "SELECT SQL_NO_CACHE id,title,author,price FROM books_mem WHERE year=" . random_int(1950, 2025)
      ],
      'hash_eq_vs_range' => [
        'name'             => 'So sánh bằng (= O(1)) vs tìm khoảng (BETWEEN không dùng HASH)',
        'mode'             => 'query_compare',
        'table'            => 'books_mem',
        'index'            => 'idx_books_hash_price',
        'col'              => 'price',
        'index_type'       => 'USING HASH',
        'labelA'           => 'Tìm khoảng: price BETWEEN (không dùng Hash)',
        'labelB'           => 'So sánh bằng: price = c (Hash Index O(1))',
        'planTitleA'       => 'EXPLAIN – tìm khoảng BETWEEN (Hash Index không áp dụng)',
        'planTitleB'       => 'EXPLAIN – so sánh bằng = (Hash Index trên MEMORY)',
        'setup'            => fn($db, $n) => prepareMemoryBooks($db, $n),
        'teardown'         => fn($db) => cleanupMemoryBooks($db),
        'query_no_index'   => function ($n) {
          $a = random_int(10000, 490000);
          return "SELECT SQL_NO_CACHE id,title,price FROM books_mem WHERE price BETWEEN $a AND " . ($a + 500);
        },
        'query_with_index' => function ($n, $sqlA) {
          preg_match('/BETWEEN (\d+) AND/', $sqlA, $m);
          $c = (int)($m[1] ?? 100000);
          return "SELECT SQL_NO_CACHE id,title,price FROM books_mem WHERE price = $c";
        },
      ],
    ]
  ],
  'fulltext' => [
    'label' => 'Full-Text Index (Inverted Index & BM25)',
    'scenarios' => [
      'ft_word' => [
        'name'       => 'Tìm từ đơn trong tên sách (MATCH AGAINST vs LIKE)',
        'index'      => 'idx_books_ft_title',
        'col'        => 'title',
        'index_type' => 'FULLTEXT',
        'labelA'     => 'Không Index: LIKE \'%từ%\'',
        'labelB'     => 'Inverted Index: BOOLEAN MODE',
        'query_no_index' => function ($n) {
          $words = ['Biển', 'Núi', 'Thành phố', 'Ký ức', 'Hành trình', 'Giấc mơ'];
          $w = $words[array_rand($words)];
          return "SELECT SQL_NO_CACHE id,title,author FROM books WHERE title LIKE '%$w%'";
        },
        'query_with_index' => function ($n, $sqlNoIndex) {
          preg_match("/LIKE '%(.*)%'/", $sqlNoIndex, $matches);
          $w = $matches[1] ?? 'Biển';
          return "SELECT SQL_NO_CACHE id,title,author FROM books WHERE MATCH(title) AGAINST('+$w' IN BOOLEAN MODE)";
        }
      ],
      'ft_phrase' => [
        'name'       => 'Tìm cụm từ chính xác ("Mùa thu", "Bất tận")',
        'index'      => 'idx_books_ft_title',
        'col'        => 'title',
        'index_type' => 'FULLTEXT',
        'labelA'     => 'Không Index: LIKE \'%cụm từ%\'',
        'labelB'     => 'Inverted Index: Phrase Search',
        'query_no_index' => function ($n) {
          $phrases = ['Mùa thu', 'Ngủ quên', 'Lái đò', 'Bất tận'];
          $p = $phrases[array_rand($phrases)];
          return "SELECT SQL_NO_CACHE id,title,author FROM books WHERE title LIKE '%$p%'";
        },
        'query_with_index' => function ($n, $sqlNoIndex) {
          preg_match("/LIKE '%(.*)%'/", $sqlNoIndex, $matches);
          $p = $matches[1] ?? 'Mùa thu';
          return "SELECT SQL_NO_CACHE id,title,author FROM books WHERE MATCH(title) AGAINST('\"$p\"' IN BOOLEAN MODE)";
        }
      ],
      'ft_bm25_ranking' => [
        'name'       => 'Tìm kiếm ngôn ngữ tự nhiên & Xếp hạng điểm BM25 (Top 20)',
        'index'      => 'idx_books_ft_title',
        'col'        => 'title',
        'index_type' => 'FULLTEXT',
        'labelA'     => 'Quét tuần tự: LIKE \'%\' (không xếp hạng)',
        'labelB'     => 'Inverted Index + Chấm điểm BM25 (Top 20)',
        'query_no_index' => function ($n) {
          $queries = ['Hành trình Mùa thu', 'Ký ức Biển xanh', 'Giấc mơ Thành phố'];
          $q = $queries[array_rand($queries)];
          $parts = explode(' ', $q);
          return "SELECT SQL_NO_CACHE id,title,author,0 AS score FROM books WHERE title LIKE '%{$parts[0]}%' AND title LIKE '%{$parts[1]}%' LIMIT 20";
        },
        'query_with_index' => function ($n, $sqlNoIndex) {
          preg_match("/LIKE '%(.*?)%' AND title LIKE '%(.*?)%'/", $sqlNoIndex, $m);
          $phrase = trim(($m[1] ?? 'Hành trình') . ' ' . ($m[2] ?? 'Mùa thu'));
          return "SELECT SQL_NO_CACHE id,title,author,MATCH(title) AGAINST('$phrase' IN NATURAL LANGUAGE MODE) AS bm25_score FROM books WHERE MATCH(title) AGAINST('$phrase' IN NATURAL LANGUAGE MODE) LIMIT 20";
        }
      ],
    ]
  ],
  'keyset' => [
    'label' => 'Keyset Pagination (Phân trang con trỏ)',
    'scenarios' => [
      'keyset_deep_page' => [
        'name'            => 'Phân trang sâu (~90% bảng): LIMIT offset, 20 vs WHERE id > last_id',
        'mode'            => 'query_compare',
        'use_existing_pk' => true,
        'index'           => 'PRIMARY',
        'col'             => 'id (PRIMARY KEY)',
        'labelA'          => 'OFFSET truyền thống: LIMIT offset, 20',
        'labelB'          => 'Keyset Pagination: WHERE id > last_id LIMIT 20',
        'planTitleA'      => 'EXPLAIN – LIMIT offset, 20 (phải đếm bỏ qua hàng trăm nghìn dòng)',
        'planTitleB'      => 'EXPLAIN – WHERE id > last_id LIMIT 20 (B+Tree nhảy thẳng tới mốc)',
        'note'            => 'Cả hai phía đều dùng Clustered B+Tree PRIMARY KEY (id); OFFSET vẫn phải đọc và đếm bỏ qua toàn bộ bản ghi đứng trước.',
        'query_no_index'  => function ($n) {
          $offset = max(20, (int)round($n * 0.9) - random_int(0, 100));
          return "SELECT SQL_NO_CACHE id,title,author,price FROM books ORDER BY id ASC LIMIT $offset, 20";
        },
        'query_with_index' => function ($n, $sqlA) {
          preg_match('/LIMIT (\d+), 20/', $sqlA, $m);
          $lastId = (int)($m[1] ?? max(1, (int)round($n * 0.9)));
          return "SELECT SQL_NO_CACHE id,title,author,price FROM books WHERE id > $lastId ORDER BY id ASC LIMIT 20";
        },
      ],
      'keyset_mid_page' => [
        'name'            => 'Phân trang giữa bảng (~50% dữ liệu): LIMIT offset, 20 vs WHERE id > last_id',
        'mode'            => 'query_compare',
        'use_existing_pk' => true,
        'index'           => 'PRIMARY',
        'col'             => 'id (PRIMARY KEY)',
        'labelA'          => 'OFFSET giữa bảng: LIMIT offset, 20',
        'labelB'          => 'Keyset Pagination: WHERE id > last_id LIMIT 20',
        'planTitleA'      => 'EXPLAIN – LIMIT offset, 20 (quét tuần tự qua 50% lá cây B+Tree)',
        'planTitleB'      => 'EXPLAIN – WHERE id > last_id LIMIT 20 (tìm kiếm nhị phân O(log n))',
        'note'            => 'Thời gian phản hồi của Keyset Pagination giữ ổn định bất kể đang xem trang đầu hay trang thứ hàng chục nghìn.',
        'query_no_index'  => function ($n) {
          $offset = max(20, (int)round($n * 0.5) - random_int(0, 100));
          return "SELECT SQL_NO_CACHE id,title,author,price FROM books ORDER BY id ASC LIMIT $offset, 20";
        },
        'query_with_index' => function ($n, $sqlA) {
          preg_match('/LIMIT (\d+), 20/', $sqlA, $m);
          $lastId = (int)($m[1] ?? max(1, (int)round($n * 0.5)));
          return "SELECT SQL_NO_CACHE id,title,author,price FROM books WHERE id > $lastId ORDER BY id ASC LIMIT 20";
        },
      ],
    ],
  ],
  'rtree' => [
    'label' => 'R-tree (Spatial Index)',
    'scenarios' => [
      'rtree_contains' => [
        'name'       => 'ST_Contains() – Đa giác bao chứa toạ độ sách',
        'index'      => 'idx_books_location',
        'col'        => 'location',
        'index_type' => 'SPATIAL',
        'query'      => function ($n) {
          $lat = random_int(10720, 10760) / 1000;
          $lng = random_int(106620, 106660) / 1000;
          $d = 0.035;
          $p1 = "$lat $lng";
          $p2 = ($lat + $d) . " $lng";
          $p3 = ($lat + $d) . " " . ($lng + $d);
          $p4 = "$lat " . ($lng + $d);
          $poly = "POLYGON(($p1, $p2, $p3, $p4, $p1))";
          return "SELECT SQL_NO_CACHE id,title,author,ST_AsText(location) as coords FROM books WHERE ST_Contains(ST_GeomFromText('$poly'), location)";
        }
      ],
      'rtree_within' => [
        'name'       => 'ST_Within() – Toạ độ sách nằm trong ranh giới đa giác',
        'index'      => 'idx_books_location',
        'col'        => 'location',
        'index_type' => 'SPATIAL',
        'query'      => function ($n) {
          $lat = random_int(10720, 10760) / 1000;
          $lng = random_int(106620, 106660) / 1000;
          $d = 0.035;
          $p1 = "$lat $lng";
          $p2 = ($lat + $d) . " $lng";
          $p3 = ($lat + $d) . " " . ($lng + $d);
          $p4 = "$lat " . ($lng + $d);
          $poly = "POLYGON(($p1, $p2, $p3, $p4, $p1))";
          return "SELECT SQL_NO_CACHE id,title,author,ST_AsText(location) as coords FROM books WHERE ST_Within(location, ST_GeomFromText('$poly'))";
        }
      ],
      'rtree_intersects' => [
        'name'       => 'ST_Intersects() – Vùng không gian giao cắt với sách',
        'index'      => 'idx_books_location',
        'col'        => 'location',
        'index_type' => 'SPATIAL',
        'query'      => function ($n) {
          $lat = random_int(10720, 10760) / 1000;
          $lng = random_int(106620, 106660) / 1000;
          $d = 0.035;
          $p1 = "$lat $lng";
          $p2 = ($lat + $d) . " $lng";
          $p3 = ($lat + $d) . " " . ($lng + $d);
          $p4 = "$lat " . ($lng + $d);
          $poly = "POLYGON(($p1, $p2, $p3, $p4, $p1))";
          return "SELECT SQL_NO_CACHE id,title,author,ST_AsText(location) as coords FROM books WHERE ST_Intersects(location, ST_GeomFromText('$poly'))";
        }
      ],
    ]
  ],
  'sargable' => [
    'label' => 'SARGable Query',
    'scenarios' => [
      'sarg_left_isbn' => [
        'name'       => 'Hàm LEFT() bọc cột ISBN  vs  LIKE tiền tố',
        'mode'       => 'query_compare',
        'index'      => 'idx_books_sarg_isbn',
        'col'        => 'isbn',
        'index_type' => 'USING BTREE',
        'labelA'     => 'Không SARGable: LEFT(isbn,4)',
        'labelB'     => 'SARGable: isbn LIKE \'xxxx%\'',
        'query_no_index' => function ($n) {
          $p = substr(isbnOf(random_int(1, $n)), 0, 4);
          return "SELECT SQL_NO_CACHE id,title,author,price FROM books WHERE LEFT(isbn,4)='$p'";
        },
        'query_with_index' => function ($n, $sqlA) {
          preg_match("/LEFT\(isbn,4\)='(\d{4})'/", $sqlA, $m);
          $p = $m[1] ?? '0000';
          return "SELECT SQL_NO_CACHE id,title,author,price FROM books WHERE isbn LIKE '$p%'";
        },
      ],
      'sarg_abs_price' => [
        'name'       => 'Hàm ABS() bọc cột giá  vs  BETWEEN',
        'mode'       => 'query_compare',
        'index'      => 'idx_books_sarg_price',
        'col'        => 'price',
        'index_type' => 'USING BTREE',
        'labelA'     => 'Không SARGable: ABS(price - c)',
        'labelB'     => 'SARGable: price BETWEEN',
        'query_no_index' => function ($n) {
          $c = random_int(20000, 480000);
          return "SELECT SQL_NO_CACHE id,title,price FROM books WHERE ABS(price - $c) <= 250";
        },
        'query_with_index' => function ($n, $sqlA) {
          preg_match('/ABS\(price - (\d+)\)/', $sqlA, $m);
          $c = (int)($m[1] ?? 100000);
          return 'SELECT SQL_NO_CACHE id,title,price FROM books WHERE price BETWEEN ' . ($c - 250) . ' AND ' . ($c + 250);
        },
      ],
      'sarg_cast_year' => [
        'name'       => 'CAST(year AS CHAR) bọc cột năm  vs  so sánh trực tiếp',
        'mode'       => 'query_compare',
        'index'      => 'idx_books_sarg_year',
        'col'        => 'year',
        'index_type' => 'USING BTREE',
        'labelA'     => 'Không SARGable: CAST(year AS CHAR)',
        'labelB'     => 'SARGable: year = 1999',
        'query_no_index' => function ($n) {
          $y = random_int(1950, 2025);
          return "SELECT SQL_NO_CACHE id,title,author FROM books WHERE CAST(year AS CHAR) = '$y'";
        },
        'query_with_index' => function ($n, $sqlA) {
          preg_match("/= '(\d{4})'/", $sqlA, $m);
          $y = (int)($m[1] ?? 2000);
          return "SELECT SQL_NO_CACHE id,title,author FROM books WHERE year = $y";
        },
      ],
    ],
  ],
  'mrr' => [
    'label' => 'Multi-Range Read (MRR)',
    'scenarios' => [
      'mrr_price_1' => [
        'name'       => 'Quét khoảng giá ~1% bảng (secondary index → tra bảng gốc)',
        'mode'       => 'switch_compare',
        'index'      => 'idx_books_mrr_price',
        'col'        => 'price',
        'index_type' => 'USING BTREE',
        'labelA'     => 'MRR tắt (mrr=off)',
        'labelB'     => 'MRR bật (mrr=on)',
        'query'      => mrrPriceRange(0.01),
      ],
      'mrr_price_5' => [
        'name'       => 'Quét khoảng giá ~5% bảng (nhiều dòng cần tra hơn)',
        'mode'       => 'switch_compare',
        'index'      => 'idx_books_mrr_price',
        'col'        => 'price',
        'index_type' => 'USING BTREE',
        'labelA'     => 'MRR tắt (mrr=off)',
        'labelB'     => 'MRR bật (mrr=on)',
        'query'      => mrrPriceRange(0.05),
      ],
      'mrr_year' => [
        'name'       => 'Quét khoảng năm xuất bản (2 năm liên tiếp)',
        'mode'       => 'switch_compare',
        'index'      => 'idx_books_mrr_year',
        'col'        => 'year',
        'index_type' => 'USING BTREE',
        'labelA'     => 'MRR tắt (mrr=off)',
        'labelB'     => 'MRR bật (mrr=on)',
        'query'      => function ($n) {
          $y = random_int(1950, 2024);
          return "SELECT SQL_NO_CACHE id,title,author,year FROM books WHERE year BETWEEN $y AND " . ($y + 1);
        },
      ],
    ],
  ],
  'composite' => [
    'label' => 'Composite Index',
    'scenarios' => [
      'comp_basic' => [
        'name'       => 'Không index vs composite (genre, year, price)',
        'index'      => 'idx_books_comp_genre_year_price',
        'cols'       => ['genre', 'year', 'price'],
        'col'        => 'genre, year, price',
        'index_type' => 'USING BTREE',
        'labelA'     => 'Không index (Full Scan)',
        'labelB'     => 'Composite (genre, year, price)',
        'query'      => function ($n) {
          return "SELECT SQL_NO_CACHE id,title,author FROM books WHERE genre='Trinh thám' AND year BETWEEN 2010 AND 2020 AND price BETWEEN 100000 AND 150000";
        },
      ],
      'comp_order' => [
        'name'       => 'So sánh thứ tự cột trong composite index',
        'mode'       => 'index_compare',
        'col'        => 'genre, year, price',
        'labelA'     => 'Sai thứ tự (price, genre, year)',
        'labelB'     => 'Đúng thứ tự (genre, year, price)',
        'indexA'     => [
          'index' => 'idx_books_comp_price_genre_year',
          'cols'  => ['price', 'genre', 'year'],
        ],
        'indexB'     => [
          'index' => 'idx_books_comp_genre_year_price_order',
          'cols'  => ['genre', 'year', 'price'],
        ],
        'query'      => function ($n) {
          return "SELECT SQL_NO_CACHE id,title,author FROM books WHERE genre='Trinh thám' AND year BETWEEN 2010 AND 2020 AND price BETWEEN 100000 AND 150000";
        },
      ],
    ],
  ],
  'cbo' => [
    'label' => 'Cost-Based Optimizer & Hash Join',
    'scenarios' => [
      'cbo_three_way_join' => [
        'name' => 'DP chọn thứ tự JOIN 3 bảng mẫu không có index',
        'mode' => 'cbo_join',
        'col' => 'join_key (bảng tạm)',
        'divisors' => [1, 4, 8],
        'labelA' => 'Thứ tự cố định: bảng lớn trước',
        'labelB' => 'CBO (DP): thứ tự chi phí thấp nhất',
      ],
      'cbo_selective_join' => [
        'name' => 'JOIN có bảng lọc mạnh (selectivity cao)',
        'mode' => 'cbo_join',
        'col' => 'join_key (bảng tạm)',
        'divisors' => [1, 2, 12],
        'labelA' => 'Thứ tự cố định: bảng lớn trước',
        'labelB' => 'CBO (DP): bắt đầu từ bảng nhỏ nhất',
      ],
      'cbo_balanced_join' => [
        'name' => 'JOIN ba bảng với kích thước cân bằng hơn',
        'mode' => 'cbo_join',
        'col' => 'join_key (bảng tạm)',
        'divisors' => [1, 2, 3],
        'labelA' => 'Thứ tự cố định: bảng lớn trước',
        'labelB' => 'CBO (DP): thứ tự chi phí thấp nhất',
      ],
      'cbo_ram_hash_probe' => [
        'name'             => 'Nạp bảng nhỏ vào Hash trên RAM (ENGINE=MEMORY) đối chiếu cột không index',
        'mode'             => 'query_compare',
        'no_index_on_a'    => true,
        'table'            => 'join_dim_mem',
        'index'            => 'idx_dim_mem_hash_isbn',
        'col'              => 'isbn',
        'index_type'       => 'USING HASH',
        'labelA'           => 'Quét bảng nhỏ không Hash index',
        'labelB'           => 'Hash table trên RAM (MEMORY) đối chiếu O(1)',
        'planTitleA'       => 'EXPLAIN – bảng nhỏ trên RAM chưa có Hash index',
        'planTitleB'       => 'EXPLAIN – bảng nhỏ trên RAM có Hash index (đối chiếu =)',
        'note'             => 'So sánh trực tiếp lúc bảng nhỏ trên RAM chưa có index (phía A) và sau khi nạp vào bảng băm USING HASH (phía B).',
        'setup'            => fn($db, $n) => prepareHashJoinTables($db, $n),
        'teardown'         => fn($db) => cleanupHashJoinTables($db),
        'query_no_index'   => fn($n) => "SELECT SQL_NO_CACHE COUNT(*) AS c FROM join_books_src b INNER JOIN join_dim_mem d ON b.isbn = d.isbn",
        'query_with_index' => fn($n) => "SELECT SQL_NO_CACHE COUNT(*) AS c FROM join_books_src b INNER JOIN join_dim_mem d ON b.isbn = d.isbn",
      ],
    ],
  ],
  'icp' => [
    'label' => 'Index Condition Pushdown (ICP)',
    'scenarios' => [
      'icp_price_genre' => [
        'name'       => 'Cùng composite index: ICP tắt vs bật',
        'mode'       => 'switch_compare',
        'switch'     => 'icp',
        'index'      => 'idx_books_icp_genre_year_price',
        'cols'       => ['genre', 'year', 'price'],
        'col'        => 'genre, year, price',
        'index_type' => 'USING BTREE',
        'labelA'     => 'ICP tắt (index_condition_pushdown=off)',
        'labelB'     => 'ICP bật (index_condition_pushdown=on)',
        'query'      => function ($n) {
          return "SELECT SQL_NO_CACHE id,title,author FROM books WHERE genre='Trinh thám' AND year BETWEEN 2010 AND 2020 AND price BETWEEN 100000 AND 150000";
        },
      ],
      'icp_like_title' => [
        'name'       => 'LIKE "%Mùa%" trên title trong năm 2020: ICP tắt vs bật',
        'mode'       => 'switch_compare',
        'switch'     => 'icp',
        'index'      => 'idx_books_icp_genre_year_title',
        'cols'       => ['genre', 'year', 'title'],
        'col'        => 'genre, year, title',
        'index_type' => 'USING BTREE',
        'labelA'     => 'ICP tắt (LIKE trên title)',
        'labelB'     => 'ICP bật (LIKE trên title)',
        'query'      => function ($n) {
          return "SELECT SQL_NO_CACHE id,author FROM books FORCE INDEX (idx_books_icp_genre_year_title) WHERE genre='Trinh thám' AND year=2020 AND title LIKE '%Mùa%'";
        },
      ],
    ],
  ]
];
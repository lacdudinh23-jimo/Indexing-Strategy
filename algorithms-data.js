const ALGORITHMS = {
  btree: {
    name: 'B-tree Index',
    badge: 'Đang hoạt động',
    ready: true,
    summary: '<strong>B-Tree Index</strong> tổ chức dữ liệu thành cây cân bằng, các khoá được giữ theo thứ tự. Tốc độ tìm kiếm giảm từ <code>O(n)</code> (quét tuần tự) xuống <code>O(log n)</code>.',
    pros: [
      'Tìm kiếm chính xác (<code>=</code>) và tìm khoảng (<code>BETWEEN</code>, <code>&gt;</code>, <code>&lt;</code>).',
      'Tối ưu sắp xếp (<code>ORDER BY</code>) và phân trang (<code>LIMIT</code>).',
      'Hỗ trợ tìm tiền tố chuỗi (<code>LIKE \'abc%\'</code>).'
    ],
    cons: [
      'Làm chậm thao tác ghi (<code>INSERT</code>, <code>UPDATE</code>, <code>DELETE</code> do phải cân bằng lại cây).',
      'Tốn dung lượng ổ đĩa và RAM (Buffer Pool) để duy trì cây chỉ mục.',
      'Không hỗ trợ tìm chuỗi chứa từ bất kỳ (<code>LIKE \'%abc\'</code>).'
    ]
  },
  hash: {
    name: 'Hash Index',
    badge: 'Đang hoạt động',
    ready: true,
    summary: '<strong>Hash Index</strong> dùng hàm băm để ánh xạ giá trị khoá thành địa chỉ ô nhớ trên bảng băm (thực nghiệm qua <code>ENGINE=MEMORY</code>), cho phép truy xuất chính xác với toán tử <code>=</code> ở độ phức tạp <code>O(1)</code> nhưng không hỗ trợ sắp xếp hay tìm theo khoảng.',
    pros: [
      'Truy xuất chính xác với phép so sánh bằng (<code>=</code>) ở độ phức tạp lý tưởng <code>O(1)</code>.',
      'Phù hợp cho tra cứu điểm (point lookup) theo khoá định danh như ISBN hoặc mã định danh.'
    ],
    cons: [
      'Không hỗ trợ tìm theo khoảng (<code>BETWEEN</code>, <code>&lt;</code>, <code>&gt;</code>) và không hỗ trợ sắp xếp (<code>ORDER BY</code>).',
      'Xung đột băm (hash collision) làm suy giảm hiệu năng khi nhiều khoá rơi vào cùng bucket.',
      'Trên MySQL/MariaDB, tạo Hash Index tường minh gắn với bảng <code>MEMORY</code> (dữ liệu nằm trên RAM).'
    ]
  },
  fulltext: {
    name: 'Full-Text Index (Inverted Index & BM25)',
    badge: 'Đang hoạt động',
    ready: true,
    summary: '<strong>Full-Text Index</strong> phân tách văn bản thành từng từ vựng (tokenization), loại bỏ từ dừng (stopwords), xây dựng bảng chỉ mục nghịch đảo (Inverted Index) trỏ ngược về danh sách bản ghi và tính điểm độ phù hợp bằng thuật toán <strong>BM25</strong> (TF-IDF cải tiến chuẩn hóa theo độ dài tài liệu).',
    pros: [
      'Tìm kiếm từ đơn, cụm từ hoặc câu tự nhiên tức thì bằng cú pháp <code>MATCH(...) AGAINST(...)</code> thay vì quét chậm <code>LIKE \'%...%\'</code>.',
      'Tự động tính điểm độ liên quan <strong>BM25</strong> trong <code>NATURAL LANGUAGE MODE</code> để xếp hạng kết quả khớp nhất lên đầu.',
      'Hỗ trợ tìm kiếm theo toán tử Boolean (<code>+từ_bắt_buộc</code>, <code>-từ_loại_trừ</code>, <code>"cụm từ"</code>).'
    ],
    cons: [
      'Chỉ áp dụng cho các cột kiểu chuỗi văn bản (<code>VARCHAR</code>, <code>TEXT</code>).',
      'Tốn tài nguyên tạo và cập nhật danh mục từ tố đảo; bỏ qua các từ dừng (stopwords) và từ ngắn dưới ngưỡng cấu hình.'
    ]
  },
  keyset: {
    name: 'Keyset Pagination (Phân trang bằng con trỏ)',
    badge: 'Đang hoạt động',
    ready: true,
    summary: '<strong>Keyset Pagination</strong> (Seek Method) thay thế cú pháp <code>LIMIT offset, count</code> truyền thống bằng điều kiện lọc theo mốc khóa cuối cùng của trang trước (<code>WHERE id &gt; last_id LIMIT 20</code>), giúp cây <strong>B+ Tree</strong> nhảy thẳng đến trang dữ liệu ở độ phức tạp <code>O(log n)</code> thay vì đếm bỏ qua hàng triệu bản ghi đầu.',
    pros: [
      'Hiệu năng ổn định tuyệt đối <code>O(log n)</code> bất kể đang xem trang đầu hay trang sâu cuối bảng.',
      'Tránh lỗi trùng lặp hoặc bỏ sót bản ghi khi dữ liệu có thêm/xóa dòng mới trong lúc người dùng đang chuyển trang.',
      'Tận dụng trực tiếp <code>PRIMARY KEY</code> hoặc <code>UNIQUE INDEX</code> sẵn có mà không tốn thêm dung lượng.'
    ],
    cons: [
      'Không hỗ trợ nhảy trực tiếp tới một số trang bất kỳ (ví dụ bấm thẳng trang 500), phù hợp với nút <em>Trang trước / Trang sau</em> hoặc cuộn vô hạn.',
      'Cột làm con trỏ bắt buộc phải có tính duy nhất và được sắp xếp đồng nhất.'
    ]
  },
  rtree: {
    name: 'R-tree (Spatial Index)',
    badge: 'Đang hoạt động',
    ready: true,
    summary: '<strong>R-Tree (Spatial Index)</strong> tổ chức dữ liệu không gian nhiều chiều theo các hình chữ nhật bao tối thiểu (MBR - Minimum Bounding Rectangle). Cực kỳ tối ưu khi tìm kiếm vị trí tọa độ địa lý (GIS).',
    pros: [
      'Cực kỳ tối ưu cho các phép tính toán hình học: <code>ST_Contains()</code>, <code>ST_Within()</code>, <code>ST_Intersects()</code>.',
      'Loại bỏ nhanh chóng các khu vực không liên quan nhờ cấu trúc cây phân nhánh MBR.',
      'Chuẩn chỉ mục không gian quốc tế được tích hợp sẵn trong MySQL InnoDB.'
    ],
    cons: [
      'Chỉ áp dụng cho các kiểu dữ liệu không gian (<code>POINT</code>, <code>POLYGON</code>, <code>GEOMETRY</code>) và cột bắt buộc phải có thuộc tính <code>NOT NULL</code>.',
      'Chi phí tính toán tái cấu trúc cây khi chèn/sửa/xoá (INSERT/UPDATE) dữ liệu không gian tương đối cao.'
    ]
  },
  sargable: {
    name: 'SARGable Query',
    badge: 'Đang hoạt động',
    ready: true,
    summary: '<strong>SARGable</strong> (Search ARGument ABLE) là câu điều kiện <code>WHERE</code> mà bộ tối ưu có thể dùng trực tiếp B-Tree để tìm. Khi bọc cột bằng hàm hoặc phép tính (<code>YEAR(col)</code>, <code>LEFT(col,4)</code>, <code>col*2</code>), giá trị trong index không còn khớp với biểu thức cần so sánh nên MySQL phải đọc mọi dòng (<code>O(n)</code>). Viết lại để cột đứng một mình ở một vế sẽ đưa về <code>O(log n)</code>.',
    pros: [
      'Không tốn thêm index hay dung lượng, chỉ cần viết lại câu truy vấn.',
      'Tận dụng được index sẵn có cho <code>=</code>, <code>BETWEEN</code>, <code>&gt;</code>, <code>&lt;</code>, <code>LIKE \'abc%\'</code>.',
      'Chênh lệch có thể từ hàng chục đến hàng nghìn lần trên bảng lớn.'
    ],
    cons: [
      'Có index mà <code>EXPLAIN</code> vẫn báo <code>type=ALL</code>, rất dễ bỏ sót nếu không đọc kế hoạch thực thi.',
      'Một số trường hợp phải đổi cách viết điều kiện (ví dụ <code>LIKE \'%abc\'</code> không thể SARGable).',
      'Nếu bắt buộc phải bọc hàm, cần dùng functional index (MySQL 8.0.13+) hoặc generated column.'
    ]
  },
  mrr: {
    name: 'Multi-Range Read (MRR)',
    badge: 'Đang hoạt động',
    ready: true,
    summary: '<strong>Multi-Range Read</strong> là kỹ thuật tối ưu của MySQL khi quét khoảng trên <em>secondary index</em>: thay vì tra bảng gốc theo thứ tự khóa phụ (ngẫu nhiên theo khóa chính, gây <em>random I/O</em>), MySQL gom các khóa chính, <strong>sắp xếp theo thứ tự</strong> rồi mới đọc, biến truy cập ngẫu nhiên thành tuần tự. Bật bằng <code>optimizer_switch=\'mrr=on,mrr_cost_based=off\'</code>, <code>EXPLAIN</code> hiện <code>Using MRR</code>.',
    pros: [
      'Giảm số lần đọc trang đĩa lặp lại và biến random I/O thành sequential I/O.',
      'Hiệu quả rõ khi bảng lớn hơn bộ nhớ đệm (Buffer Pool) và khoảng quét trả về nhiều dòng.',
      'Không cần đổi câu truy vấn hay cấu trúc bảng, chỉ là cờ của bộ tối ưu.'
    ],
    cons: [
      'Tốn bộ nhớ và CPU để gom và sắp xếp khóa chính (<code>read_rnd_buffer_size</code>).',
      'Khi dữ liệu đã nằm trong RAM hoặc khoảng quét nhỏ, MRR có thể không nhanh hơn, thậm chí chậm hơn.',
      'Mặc định bộ tối ưu hiếm khi chọn MRR (<code>mrr_cost_based=on</code>); chỉ áp dụng cho truy vấn cần tra lại bảng gốc (không phải covering index).'
    ]
  },
  composite: {
    name: 'Composite Index',
    badge: 'Đang hoạt động',
    ready: true,
    summary: '<strong>Composite index</strong> lưu nhiều cột theo thứ tự; bộ tối ưu tận dụng tốt nhất tiền tố trái, thường đặt cột so sánh bằng trước cột khoảng.',
    pros: [
      'Một composite index có thể phục vụ nhiều điều kiện WHERE theo thứ tự tiền tố trái.',
      'Thứ tự cột phù hợp giúp giảm phạm vi cần quét và có thể phục vụ nhiều truy vấn liên quan.'
    ],
    cons: [
      'Thứ tự cột quan trọng; sau cột điều kiện khoảng đầu tiên, các cột sau thường không thu hẹp tiếp phạm vi quét.',
      'Index rộng làm tăng dung lượng và chi phí ghi; kết quả còn phụ thuộc dữ liệu và optimizer.'
    ]
  },
  icp: {
    name: 'Index Condition Pushdown (ICP)',
    badge: 'Đang hoạt động',
    ready: true,
    summary: '<strong>Index Condition Pushdown</strong> cho phép storage engine kiểm tra điều kiện trên các cột index trước khi đọc đầy đủ dòng trong bảng. Đây là tối ưu truy vấn, không phải một loại index riêng; demo dùng composite B-tree để so sánh.',
    pros: [
      'Có thể giảm số lần đọc dòng đầy đủ khi điều kiện trên index loại bỏ nhiều kết quả.',
      'Bật/tắt qua <code>optimizer_switch</code> và đối chiếu trong <code>EXPLAIN</code>.',
      'So sánh dùng cùng truy vấn và cùng index, chỉ thay đổi trạng thái ICP.',
      'Kịch bản LIKE dùng `(genre, title)`: điều kiện bằng trên genre tìm prefix, còn LIKE trên title được kiểm tra trong index.'
    ],
    cons: [
      'Chỉ hữu ích khi truy vấn cần đọc các cột ngoài index; covering index không cần tra lại dòng.',
      'LIKE với wildcard đầu (`%từ%`) không thể tự tìm kiếm bằng B-tree; ICP chỉ được minh họa ở đây nhờ điều kiện bằng trên genre và index `(genre, title)`.',
      'Optimizer và engine phải hỗ trợ, và EXPLAIN mới xác nhận ICP thực sự được áp dụng.',
      'Thời gian thực tế phụ thuộc dữ liệu, cache và phiên bản MySQL/MariaDB.'
    ]
  },
  cbo: {
    name: 'Cost-Based Optimizer & Hash Join',
    badge: 'Đang hoạt động',
    ready: true,
    summary: '<strong>Cost-Based Optimizer (CBO)</strong> sử dụng quy hoạch động kết hợp thống kê phân phối dữ liệu (số dòng, NDV) để tìm thứ tự nối bảng ít tốn chi phí nhất, sau đó nạp bảng nhỏ vào bảng băm trên RAM để đối chiếu <code>O(1)</code> khi các cột nối không có Index.',
    pros: [
      'Quy hoạch động đánh giá các thứ tự JOIN dựa trên thống kê kích thước và độ chọn lọc thay vì thứ tự cố định.',
      'Nạp bảng nhỏ vào cấu trúc băm trên RAM giúp đối chiếu khóa nối nhanh khi cột nối chưa có Index.',
      'Hỗ trợ cả kịch bản so sánh thứ tự JOIN bằng quy hoạch động và thực nghiệm đối chiếu trên bảng băm RAM.'
    ],
    cons: [
      'Ước lượng chi phí phụ thuộc độ chính xác của thống kê và phân bố dữ liệu thực tế.',
      'MariaDB/MySQL có cơ chế thực thi JOIN riêng trong <code>EXPLAIN</code> nên phần nạp bảng nhỏ vào Hash trên RAM được minh họa kết hợp với bảng <code>MEMORY</code>.',
      'Cần chú ý giới hạn bộ nhớ RAM khi nạp bảng băm cho tập dữ liệu lớn.'
    ]
  }
};
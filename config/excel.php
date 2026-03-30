<?php
return [
    'allowed_types' => ['xlsx', 'xls', 'csv'],
    'max_file_size' => 5242880,
    'upload_path' => ROOT_PATH . 'admin/uploads/excel_temp/',
    'sheet_index' => 0,
    'start_row' => 2,
    
    'column_mapping' => [
        'ma_sinhvien' => 'A',
        'hoten' => 'B',
        'ngay_sinh' => 'C',
        'gioi_tinh' => 'D',
        'id_lop' => 'E',
        'email' => 'F',
        'sdt' => 'G'
    ]
];


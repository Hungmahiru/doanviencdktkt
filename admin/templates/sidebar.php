<?php
$menuItems = [
    'dashboard' => ['icon' => 'dashboard', 'label' => $lang['menu']['dashboard'], 'section' => 'overview', 'order' => 1],
    'khoa' => ['icon' => 'layers', 'label' => $lang['menu']['khoa'], 'section' => 'data', 'order' => 2],
    'lop' => ['icon' => 'grid', 'label' => $lang['menu']['lop'], 'section' => 'data', 'order' => 3],
    'users' => ['icon' => 'users', 'label' => $lang['menu']['students'], 'section' => 'data', 'order' => 4],
    'activities' => ['icon' => 'calendar', 'label' => $lang['menu']['activities'], 'section' => 'content', 'order' => 5],
    'thamgia' => ['icon' => 'checklist', 'label' => $lang['menu']['thamgia'], 'section' => 'content', 'order' => 6],
    'diem' => ['icon' => 'chart', 'label' => $lang['menu']['diem'], 'section' => 'data', 'order' => 7],
    'khenthuong' => ['icon' => 'award', 'label' => $lang['menu']['khenthuong'], 'section' => 'content', 'order' => 8],
    'doanphi' => ['icon' => 'dollar', 'label' => $lang['menu']['doanphi'], 'section' => 'finance', 'order' => 9],
    'banch' => ['icon' => 'user-plus', 'label' => $lang['menu']['banch'], 'section' => 'finance', 'order' => 10],
    'news' => ['icon' => 'file', 'label' => $lang['menu']['news'], 'section' => 'content', 'order' => 11],
    'documents' => ['icon' => 'document', 'label' => $lang['menu']['documents'], 'section' => 'content', 'order' => 12],
    'chatbot' => ['icon' => 'message', 'label' => $lang['menu']['chatbot'], 'section' => 'tools', 'order' => 13],
    'settings' => ['icon' => 'settings', 'label' => $lang['menu']['settings'], 'section' => 'tools', 'order' => 14],
    'thungrac' => ['icon' => 'trash', 'label' => $lang['menu']['thungrac'], 'section' => 'tools', 'order' => 15]
];

// Sắp xếp menu chỉ theo order (bỏ qua section để hiển thị theo thứ tự mong muốn)
uasort($menuItems, function($a, $b) {
    return ($a['order'] ?? 999) <=> ($b['order'] ?? 999);
});

$sections = [
    'overview' => 'TỔNG QUAN',
    'data' => 'QUẢN LÝ DỮ LIỆU',
    'content' => 'NỘI DUNG',
    'finance' => 'TÀI CHÍNH & TỔ CHỨC',
    'tools' => 'CÔNG CỤ & HỆ THỐNG'
];

$icons = [
    'dashboard' => '<rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect>',
    'users' => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path>',
    'layers' => '<polygon points="12 2 2 7 12 12 22 7 12 2"></polygon><polyline points="2 17 12 22 22 17"></polyline><polyline points="2 12 12 17 22 12"></polyline>',
    'grid' => '<rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect>',
    'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line>',
    'checklist' => '<polyline points="9 11 12 14 22 4"></polyline><path d="M21 21H4a1 1 0 0 1-1-1V4"></path><path d="M3 7h6"></path><path d="M3 13h6"></path><path d="M3 19h6"></path>',
    'award' => '<circle cx="12" cy="8" r="7"></circle><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"></polyline>',
    'file' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline>',
    'document' => '<path d="M13 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"></path><polyline points="13 2 13 9 20 9"></polyline>',
    'dollar' => '<line x1="12" y1="1" x2="12" y2="23"></line><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path>',
    'user-plus' => '<path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="8.5" cy="7" r="4"></circle><line x1="20" y1="8" x2="20" y2="14"></line><line x1="23" y1="11" x2="17" y2="11"></line>',
    'message' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>',
    'settings' => '<circle cx="12" cy="12" r="3"></circle><path d="M12 1v6m0 6v6M5.64 5.64l4.24 4.24m4.24 4.24l4.24 4.24M1 12h6m6 0h6M5.64 18.36l4.24-4.24m4.24-4.24l4.24-4.24"></path>',
    'trash' => '<polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line>',
    'chart' => '<path d="M3 3v18h18"></path><rect x="7" y="13" width="3" height="5"></rect><rect x="12" y="9" width="3" height="9"></rect><rect x="17" y="5" width="3" height="13"></rect>'
];

$currentSection = '';
?>
<aside class="admin-sidebar" id="adminSidebar">
    <nav class="sidebar-nav">
        <?php foreach ($menuItems as $itemPage => $itemData): ?>
            <?php if ($currentSection !== $itemData['section']): ?>
                <?php if ($currentSection !== ''): ?>
                    </div>
                <?php endif; ?>
                <div class="nav-section">
                    <span class="nav-section-title"><?= $sections[$itemData['section']] ?></span>
                <?php $currentSection = $itemData['section']; ?>
            <?php endif; ?>
            
            <?php
            $pageHash = SecureAccess::encryptPage($itemPage);
            $url = 'dashboard.php?p=' . $pageHash;
            $isActive = $page === $itemPage ? 'active' : '';
            ?>
            <a href="<?= $url ?>" class="nav-item <?= $isActive ?>">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <?= $icons[$itemData['icon']] ?>
                </svg>
                <span><?= $itemData['label'] ?></span>
            </a>
        <?php endforeach; ?>
        </div>
    </nav>
</aside>

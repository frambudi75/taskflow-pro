<?php
if (!defined('IN_APP')) exit('Akses Ditolak');
// pages/dashboard.php - Executive Glassmorphic Dashboard with Interactive Widgets
$user_id = (int)$_SESSION['user_id'];

// Get statistics (with caching for 10 minutes)
$cache_key_stats = "dashboard_stats_user_" . $user_id;
$dashboard_stats = getCache($cache_key_stats);

if ($dashboard_stats === null) {
    $stmt = $pdo->prepare("SELECT COUNT(*) as total_todos FROM todos WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $total_todos = (int)$stmt->fetch()['total_todos'];

    $stmt = $pdo->prepare("SELECT COUNT(*) as completed_todos FROM todos WHERE user_id = ? AND completed = 1");
    $stmt->execute([$user_id]);
    $completed_todos = (int)$stmt->fetch()['completed_todos'];

    $stmt = $pdo->prepare("SELECT COUNT(*) as total_notes FROM notes WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $total_notes = (int)$stmt->fetch()['total_notes'];

    $stmt = $pdo->prepare("SELECT COUNT(*) as total_docs FROM documents WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $total_docs = (int)$stmt->fetch()['total_docs'];

    $dashboard_stats = [
        'total_todos'     => $total_todos,
        'completed_todos' => $completed_todos,
        'total_notes'     => $total_notes,
        'total_docs'      => $total_docs,
    ];
    setCache($cache_key_stats, $dashboard_stats, 600);
} else {
    $total_todos     = (int)$dashboard_stats['total_todos'];
    $completed_todos = (int)$dashboard_stats['completed_todos'];
    $total_notes     = (int)$dashboard_stats['total_notes'];
    $total_docs      = (int)$dashboard_stats['total_docs'];
}

// Recent todos (next 7 days)
$stmt = $pdo->prepare("SELECT * FROM todos WHERE user_id = ? AND todo_date >= CURDATE() AND todo_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY) ORDER BY todo_date ASC LIMIT 5");
$stmt->execute([$user_id]);
$upcoming_todos = $stmt->fetchAll();

// Recent notes
$stmt = $pdo->prepare("SELECT * FROM notes WHERE user_id = ? ORDER BY updated_at DESC LIMIT 2");
$stmt->execute([$user_id]);
$recent_notes = $stmt->fetchAll();

// Recent documents
$stmt = $pdo->prepare("SELECT * FROM documents WHERE user_id = ? ORDER BY upload_date DESC LIMIT 3");
$stmt->execute([$user_id]);
$recent_docs = $stmt->fetchAll();

// Recent activities (Latest 5 events across the system)
$stmt = $pdo->query("SELECT a.*, u.display_name, u.profile_photo FROM activities a LEFT JOIN users u ON a.user_id = u.id ORDER BY a.created_at DESC LIMIT 5");
$dash_recent_activities = $stmt->fetchAll();

// Admin stats
$admin_stats = null;
if (isAdmin()) {
    $cache_key_admin  = "dashboard_admin_stats";
    $admin_stats_cache = getCache($cache_key_admin);
    if ($admin_stats_cache === null) {
        $stmt = $pdo->query("SELECT COUNT(*) as total_users FROM users");
        $total_users = (int)$stmt->fetch()['total_users'];
        $stmt = $pdo->query("SELECT COUNT(*) as admin_users FROM users WHERE role = 'administrator'");
        $admin_users = (int)$stmt->fetch()['admin_users'];
        $stmt = $pdo->query("SELECT COUNT(*) as total_system_todos FROM todos");
        $total_system_todos = (int)$stmt->fetch()['total_system_todos'];
        $stmt = $pdo->query("SELECT COUNT(*) as total_system_notes FROM notes");
        $total_system_notes = (int)$stmt->fetch()['total_system_notes'];
        $stmt = $pdo->query("SELECT COUNT(*) as total_system_docs FROM documents");
        $total_system_docs = (int)$stmt->fetch()['total_system_docs'];
        $admin_stats = [
            'total_users'          => $total_users,
            'admin_users'          => $admin_users,
            'total_system_todos'   => $total_system_todos,
            'total_system_notes'   => $total_system_notes,
            'total_system_docs'    => $total_system_docs,
        ];
        setCache($cache_key_admin, $admin_stats, 900);
    } else {
        $admin_stats = $admin_stats_cache;
    }
}

// Avatar
$profilePhoto = $_SESSION['profile_photo'] ?? null;
$avatarSrc = $profilePhoto && file_exists(__DIR__ . '/../uploads/avatars/' . $profilePhoto)
    ? 'uploads/avatars/' . $profilePhoto
    : getAvatarDataUri($_SESSION['display_name'] ?? 'User', 44);

$pct      = $total_todos > 0 ? round(($completed_todos / $total_todos) * 100) : 0;
$hour     = (int)date('H');
$greeting = $hour < 11 ? 'Selamat Pagi' : ($hour < 15 ? 'Selamat Siang' : ($hour < 18 ? 'Selamat Sore' : 'Selamat Malam'));

$days_id   = ['Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa', 'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu'];
$months_id = ['January' => 'Januari', 'February' => 'Februari', 'March' => 'Maret', 'April' => 'April', 'May' => 'Mei', 'June' => 'Juni', 'July' => 'Juli', 'August' => 'Agustus', 'September' => 'September', 'October' => 'Oktober', 'November' => 'November', 'December' => 'Desember'];
$indo_date = ($days_id[date('l')] ?? date('l')) . ', ' . date('d') . ' ' . ($months_id[date('F')] ?? date('F')) . ' ' . date('Y');

// Get 7-Day Trend: Productivity (Todos)
$productivity_data   = [];
$labels              = [];
$day_names           = ['Sun'=>'Min','Mon'=>'Sen','Tue'=>'Sel','Wed'=>'Rab','Thu'=>'Kam','Fri'=>'Jum','Sat'=>'Sab'];

for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $dShort = date('D', strtotime($date));
    $dayLabel = ($day_names[$dShort] ?? $dShort) . ' (' . date('d/m', strtotime($date)) . ')';
    $labels[] = $dayLabel;

    // Completed Todos
    $stmtT = $pdo->prepare("SELECT COUNT(*) as count FROM todos WHERE user_id = ? AND completed = 1 AND todo_date = ?");
    $stmtT->execute([$user_id, $date]);
    $productivity_data[] = (int)($stmtT->fetch()['count'] ?? 0);
}

$has_productivity_activity = array_sum($productivity_data) > 0;

// Tag Workload Summary for Dashboard
$dash_tag_summary = [];
try {
    $stmtTagSum = $pdo->prepare("
        SELECT 
            COALESCE(NULLIF(TRIM(tag), ''), 'Tanpa Tag') AS tag_name,
            COUNT(*) AS total_cnt,
            SUM(CASE WHEN status = 'done' OR completed = 1 THEN 1 ELSE 0 END) AS done_cnt
        FROM todos
        WHERE user_id = ?
        GROUP BY tag_name
        ORDER BY total_cnt DESC
        LIMIT 6
    ");
    $stmtTagSum->execute([$user_id]);
    $dash_tag_summary = $stmtTagSum->fetchAll(PDO::FETCH_ASSOC);
} catch (\Throwable $e) {}

// Helper relative time
if (!function_exists('dashTimeAgo')) {
    function dashTimeAgo($datetime) {
        if (!$datetime) return '-';
        $time = strtotime($datetime);
        $diff = time() - $time;
        if ($diff < 60) return 'Baru saja';
        if ($diff < 3600) return round($diff / 60) . 'm lalu';
        if ($diff < 86400) return round($diff / 3600) . 'j lalu';
        if ($diff < 172800) return 'Kemarin';
        return date('d/m', $time);
    }
}

// Helper document file type badge & icon
if (!function_exists('dashDocTypeInfo')) {
    function dashDocTypeInfo($docName) {
        $ext = strtolower(pathinfo($docName ?? '', PATHINFO_EXTENSION));
        if (in_array($ext, ['pdf'])) {
            return ['PDF', 'bg-rose-50 text-rose-600 border-rose-200 dark:bg-rose-950/60 dark:text-rose-400 dark:border-rose-900/50'];
        } elseif (in_array($ext, ['doc', 'docx', 'txt', 'rtf'])) {
            return ['DOC', 'bg-blue-50 text-blue-600 border-blue-200 dark:bg-blue-950/60 dark:text-blue-400 dark:border-blue-900/50'];
        } elseif (in_array($ext, ['xls', 'xlsx', 'csv'])) {
            return ['XLS', 'bg-emerald-50 text-emerald-600 border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-400 dark:border-emerald-900/50'];
        } elseif (in_array($ext, ['zip', 'rar', '7z', 'tar', 'gz'])) {
            return ['ZIP', 'bg-amber-50 text-amber-600 border-amber-200 dark:bg-amber-950/60 dark:text-amber-400 dark:border-amber-900/50'];
        } elseif (in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'svg'])) {
            return ['IMG', 'bg-violet-50 text-violet-600 border-violet-200 dark:bg-violet-950/60 dark:text-violet-400 dark:border-violet-900/50'];
        }
        return ['FILE', 'bg-slate-50 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-400 dark:border-slate-700'];
    }
}

// Helper format activity log with dynamic soft status badges
if (!function_exists('formatActivityAction')) {
    function formatActivityAction($action) {
        $escaped = htmlspecialchars($action);
        // Replace status keywords with soft-accent badges
        $escaped = preg_replace(
            '/\bDONE\b/i',
            '<span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-black uppercase tracking-wider bg-emerald-100 text-emerald-800 border border-emerald-200">SELESAI</span>',
            $escaped
        );
        $escaped = preg_replace(
            '/\bIN_PROGRESS\b/i',
            '<span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-black uppercase tracking-wider bg-sky-100 text-sky-800 border border-sky-200">PROSES</span>',
            $escaped
        );
        $escaped = preg_replace(
            '/\bTODO\b/i',
            '<span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-black uppercase tracking-wider bg-amber-100 text-amber-800 border border-amber-200">ANTREAN</span>',
            $escaped
        );
        return $escaped;
    }
}
?>

<style>
@keyframes barFill {
    from { width: 0 !important; }
}

/* Crisp White Card Surface with Specular Edge */
.glass-surface {
    background: #FFFFFF;
    border: 1px solid rgba(226, 232, 240, 0.9);
    border-radius: 20px;
    box-shadow: 0 1px 3px 0 rgba(15, 23, 42, 0.04);
    position: relative;
    transition: all 0.22s cubic-bezier(0.16, 1, 0.3, 1);
}
.dark .glass-surface {
    background: rgba(15, 23, 42, 0.85);
    border-color: rgba(30, 41, 59, 0.85);
    box-shadow: 0 6px 24px -2px rgba(0, 0, 0, 0.35);
}

.dash-stat-card {
    background: #FFFFFF;
    border: 1px solid rgba(226, 232, 240, 0.9);
    border-radius: 20px;
    padding: 20px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    gap: 10px;
    position: relative;
    overflow: hidden;
    transition: all 0.22s cubic-bezier(0.16, 1, 0.3, 1);
    box-shadow: 0 1px 3px 0 rgba(15, 23, 42, 0.04);
}
.dark .dash-stat-card {
    background: rgba(15, 23, 42, 0.85);
    border-color: rgba(30, 41, 59, 0.85);
    box-shadow: 0 6px 20px -2px rgba(0, 0, 0, 0.35);
}
.dash-stat-card:hover { 
    transform: translateY(-2px); 
    border-color: rgba(30, 92, 230, 0.35);
    box-shadow: 0 10px 24px -4px rgba(30, 92, 230, 0.12); 
}
.dark .dash-stat-card:hover {
    border-color: #334155;
    box-shadow: 0 12px 26px -4px rgba(0, 0, 0, 0.45);
}

.dash-stat-card .stat-icon {
    transition: transform 0.22s ease;
}
.dash-stat-card:hover .stat-icon {
    transform: scale(1.08);
}

.d-section-head {
    display: flex; align-items: center; justify-content: space-between;
    padding: 15px 20px; border-bottom: 1px solid rgba(241, 245, 249, 1);
}
.dark .d-section-head { border-color: rgba(30, 41, 59, 0.8); }
.d-section-head h3 { font-size: 13.5px; font-weight: 800; color: #0f172a; margin: 0; }
.dark .d-section-head h3 { color: #f8fafc; }
.d-section-head a { 
    font-size: 12px; font-weight: 700; color: #1E5CE6; text-decoration: none; 
    transition: all 0.2s;
}
.dark .d-section-head a { color: #60a5fa; }
.d-section-head a:hover { 
    color: #1749b8; transform: translateX(2px);
}

.d-row {
    display: flex; align-items: center; gap: 12px;
    padding: 12px 18px; border-bottom: 1px solid rgba(241, 245, 249, 0.9);
    transition: all 0.18s cubic-bezier(0.16, 1, 0.3, 1);
}
.dark .d-row { border-color: rgba(30, 41, 59, 0.7); }
.d-row:last-child { border-bottom: none; }
.d-row:hover { 
    background: rgba(248, 250, 252, 0.9); 
    transform: translateX(2px);
}
.dark .d-row:hover { 
    background: rgba(255, 255, 255, 0.03); 
}

.pb-bg { 
    background: #f1f5f9; 
    border-radius: 100px; height: 5px; margin-top: 6px; overflow: hidden;
}
.dark .pb-bg { background: #1e293b; }
.pb-fill { 
    height: 5px; border-radius: 100px; 
    transition: width 0.8s cubic-bezier(0.16, 1, 0.3, 1);
    animation: barFill 0.9s cubic-bezier(0.16, 1, 0.3, 1) forwards;
}

.quick-action-btn {
    transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
}
.quick-action-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px -2px rgba(15, 23, 42, 0.08);
}

.chart-container { position: relative; height: 230px; width: 100%; padding: 10px 16px 16px; }
</style>

<div class="p-4 md:p-6 w-full space-y-6">

    <!-- Dashboard Header Section (Clean Goodle Drive Standard) -->
    <div class="rounded-2xl p-6 bg-white dark:bg-slate-900/90 border border-slate-200/80 dark:border-slate-800 shadow-xs flex flex-col lg:flex-row lg:items-center justify-between gap-6">
        <!-- Left: User Identity & Greeting -->
        <div class="flex items-center gap-4 md:gap-5 min-w-0">
            <div class="relative w-12 h-12 md:w-14 md:h-14 rounded-2xl p-0.5 border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 flex-shrink-0 shadow-2xs">
                <img src="<?php echo htmlspecialchars($avatarSrc); ?>" alt="Avatar" class="w-full h-full object-cover rounded-[14px]">
                <span class="absolute -bottom-0.5 -right-0.5 w-3.5 h-3.5 rounded-full bg-emerald-500 border-2 border-white dark:border-slate-900"></span>
            </div>
            <div class="min-w-0">
                <div class="inline-flex items-center gap-1.5 px-3 py-0.5 rounded-full bg-blue-50 dark:bg-blue-950/60 border border-blue-100 dark:border-blue-800/70 text-[#1E5CE6] dark:text-blue-400 text-[11px] font-extrabold uppercase tracking-wider mb-1.5">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" class="text-[#1E5CE6] dark:text-blue-400"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                    <span><?php echo $indo_date; ?></span>
                </div>
                <h1 class="text-xl md:text-2xl font-black text-slate-800 dark:text-white tracking-tight mb-0.5">
                    <?php echo $greeting; ?>, <?php echo htmlspecialchars($_SESSION['display_name'] ?? 'User'); ?>
                </h1>
                <p class="text-slate-500 dark:text-slate-400 text-xs md:text-sm font-medium leading-relaxed max-w-xl">
                    <?php echo ($total_todos - $completed_todos) > 0
                        ? ($total_todos - $completed_todos) . ' agenda tugas menunggu diselesaikan hari ini. Pertahankan fokus dan produktivitas Anda.'
                        : 'Seluruh target agenda kerja Anda hari ini telah tercapai dengan sukses.'; ?>
                </p>
            </div>
        </div>

        <!-- Right Side: Circular Progress Ring Widget (Matches exact design) + Quick Task Action -->
        <div class="flex flex-wrap items-center gap-3.5 flex-shrink-0">
            <!-- Exact Circular Progress Ring Badge -->
            <div class="flex items-center gap-3 px-4 py-2 rounded-2xl bg-white dark:bg-slate-800/80 border border-slate-200/90 dark:border-slate-700/80 shadow-2xs">
                <!-- SVG Circular Progress Ring -->
                <div class="relative w-10 h-10 flex items-center justify-center shrink-0">
                    <svg class="w-10 h-10 transform -rotate-90" viewBox="0 0 36 36">
                        <circle cx="18" cy="18" r="15.5" stroke="currentColor" class="text-slate-200 dark:text-slate-700" stroke-width="3" fill="none" />
                        <circle cx="18" cy="18" r="15.5" stroke="#10B981" stroke-width="3" stroke-linecap="round" fill="none"
                                stroke-dasharray="97.4"
                                stroke-dashoffset="<?php echo 97.4 - (97.4 * min(100, max(0, $pct)) / 100); ?>"
                                style="transition: stroke-dashoffset 1s ease-in-out;" />
                    </svg>
                    <span class="absolute font-black text-[10px] text-slate-800 dark:text-white tracking-tight"><?php echo $pct; ?>%</span>
                </div>
                <div class="min-w-[90px]">
                    <div class="text-[9.5px] font-extrabold uppercase tracking-wider text-slate-400">Progres Hari Ini</div>
                    <div class="text-xs font-black text-slate-800 dark:text-white tracking-tight leading-tight"><?php echo $completed_todos; ?> dari <?php echo $total_todos; ?> tuntas</div>
                </div>
            </div>

            <!-- Single Purpose Primary Button -->
            <a href="?page=calendar" class="px-4 py-2.5 rounded-xl bg-[#1E5CE6] hover:bg-[#1749B8] active:scale-95 text-white font-bold text-xs transition-colors flex items-center gap-2 shadow-md shadow-blue-600/20">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                <span>+ Buat Tugas Cepat</span>
            </a>
        </div>
    </div>

    <!-- STAT CARDS (Clean Goodle Drive System with Dominant Numbers) -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 md:gap-5">
        
        <!-- CARD 1: TOTAL TUGAS -->
        <div class="dash-stat-card">
            <!-- Top Row: Label left, Icon right -->
            <div class="flex items-center justify-between">
                <span class="text-[11px] font-extrabold uppercase tracking-wider text-slate-400">Total Tugas</span>
                <div class="stat-icon w-8 h-8 rounded-xl bg-blue-50 dark:bg-blue-950/60 text-[#1E5CE6] dark:text-blue-400 flex items-center justify-center border border-blue-100 dark:border-blue-800/70">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"><polyline points="9 11 12 14 22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
                </div>
            </div>
            <!-- Middle Row: Dominant Big Number Anchor -->
            <div class="my-1.5">
                <div class="text-3xl font-black text-slate-900 dark:text-white tracking-tight leading-none counter-value" data-target="<?php echo $total_todos; ?>">0</div>
            </div>
            <!-- Bottom Row: Status pill & micro-copy -->
            <div class="flex items-center gap-2 mt-auto">
                <span class="inline-flex items-center gap-1 text-[10px] font-bold px-2 py-0.5 rounded-md bg-blue-50 dark:bg-blue-950/60 text-[#1E5CE6] dark:text-blue-400 border border-blue-100 dark:border-blue-800/70">
                    <span class="w-1.5 h-1.5 rounded-full bg-[#1E5CE6] dark:bg-blue-400"></span>
                    <?php echo $completed_todos; ?> Selesai
                </span>
                <span class="text-[11px] font-semibold text-slate-400">· <?php echo $pct; ?>% rasio</span>
            </div>
            <!-- Progress Bar -->
            <div class="pb-bg"><div class="pb-fill bg-[#1E5CE6]" style="width:<?php echo $pct; ?>%"></div></div>
        </div>

        <!-- CARD 2: PENYELESAIAN -->
        <div class="dash-stat-card">
            <!-- Top Row: Label left, Icon right -->
            <div class="flex items-center justify-between">
                <span class="text-[11px] font-extrabold uppercase tracking-wider text-slate-400">Penyelesaian</span>
                <div class="stat-icon w-8 h-8 rounded-xl bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400 flex items-center justify-center border border-emerald-100 dark:border-emerald-800/70">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                </div>
            </div>
            <!-- Middle Row: Dominant Big Number Anchor -->
            <div class="my-1.5">
                <div class="text-3xl font-black text-slate-900 dark:text-white tracking-tight leading-none">
                    <span class="counter-value" data-target="<?php echo $pct; ?>">0</span><span class="text-xl font-bold text-slate-500 dark:text-slate-400 ml-0.5">%</span>
                </div>
            </div>
            <!-- Bottom Row: Status pill & micro-copy -->
            <div class="flex items-center gap-2 mt-auto">
                <span class="inline-flex items-center gap-1 text-[10px] font-bold px-2 py-0.5 rounded-md bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-400 border border-emerald-200/60 dark:border-emerald-800/70">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                    <?php echo $completed_todos; ?> dari <?php echo $total_todos; ?> tercapai
                </span>
            </div>
            <!-- Horizontal Progress Bar -->
            <div class="pb-bg"><div class="pb-fill bg-emerald-500" style="width:<?php echo $pct; ?>%"></div></div>
        </div>

        <!-- CARD 3: CATATAN & IDE -->
        <div class="dash-stat-card">
            <!-- Top Row: Label left, Icon right -->
            <div class="flex items-center justify-between">
                <span class="text-[11px] font-extrabold uppercase tracking-wider text-slate-400">Catatan &amp; Ide</span>
                <div class="stat-icon w-8 h-8 rounded-xl bg-purple-50 dark:bg-purple-950/60 text-purple-600 dark:text-purple-400 flex items-center justify-center border border-purple-100 dark:border-purple-800/70">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/></svg>
                </div>
            </div>
            <!-- Middle Row: Dominant Big Number Anchor -->
            <div class="my-1.5">
                <div class="text-3xl font-black text-slate-900 dark:text-white tracking-tight leading-none counter-value" data-target="<?php echo $total_notes; ?>">0</div>
            </div>
            <!-- Bottom Row: Status pill & micro-copy -->
            <div class="flex items-center gap-2 mt-auto">
                <span class="inline-flex items-center gap-1.5 text-[10px] font-bold px-2 py-0.5 rounded-md bg-purple-50 dark:bg-purple-950/60 text-purple-700 dark:text-purple-400 border border-purple-200/60 dark:border-purple-800/70">
                    <span class="w-1.5 h-1.5 rounded-full bg-purple-500"></span>
                    <?php echo $total_notes; ?> catatan aktif
                </span>
            </div>
            <!-- Progress Bar -->
            <div class="pb-bg"><div class="pb-fill bg-purple-500" style="width:<?php echo min(100, $total_notes * 20); ?>%"></div></div>
        </div>

        <!-- CARD 4: DOKUMEN ARSIP -->
        <div class="dash-stat-card">
            <!-- Top Row: Label left, Icon right -->
            <div class="flex items-center justify-between">
                <span class="text-[11px] font-extrabold uppercase tracking-wider text-slate-400">Dokumen Arsip</span>
                <div class="stat-icon w-8 h-8 rounded-xl bg-sky-50 dark:bg-sky-950/60 text-sky-600 dark:text-sky-400 flex items-center justify-center border border-sky-100 dark:border-sky-800/70">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
                </div>
            </div>
            <!-- Middle Row: Dominant Big Number Anchor -->
            <div class="my-1.5">
                <div class="text-3xl font-black text-slate-900 dark:text-white tracking-tight leading-none counter-value" data-target="<?php echo $total_docs; ?>">0</div>
            </div>
            <!-- Bottom Row: Status pill & micro-copy -->
            <div class="flex items-center gap-2 mt-auto">
                <span class="inline-flex items-center gap-1.5 text-[10px] font-bold px-2 py-0.5 rounded-md bg-sky-50 dark:bg-sky-950/60 text-sky-700 dark:text-sky-400 border border-sky-200/60 dark:border-sky-800/70">
                    <span class="w-1.5 h-1.5 rounded-full bg-sky-500"></span>
                    <?php echo $total_docs; ?> berkas tersimpan
                </span>
            </div>
            <!-- Progress Bar -->
            <div class="pb-bg"><div class="pb-fill bg-sky-500" style="width:<?php echo min(100, $total_docs * 20); ?>%"></div></div>
        </div>

    </div>

    <!-- MAIN GRID (Balanced 2-Column Architecture: 7 Cols Left, 5 Cols Right) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

        <!-- LEFT COLUMN (7 Cols: Grafik Tren, Aktivitas Terkini, Catatan) -->
        <div class="lg:col-span-7 flex flex-col gap-6">

            <!-- 1. Productivity Chart (Balanced Aspect Ratio & Compact Empty State) -->
            <div class="glass-surface overflow-hidden">
                <div class="d-section-head flex-wrap gap-2">
                    <div class="flex items-center gap-2.5">
                        <div class="w-7 h-7 rounded-lg bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 flex items-center justify-center border border-indigo-100 dark:border-indigo-900/50">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                        </div>
                        <div>
                            <h3 class="text-sm font-extrabold text-slate-900 dark:text-white">Grafik Tren Produktivitas</h3>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400 font-medium mt-0.5">Tren penyelesaian tugas 7 hari terakhir</p>
                        </div>
                    </div>
                    <span class="text-[11px] font-bold px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200/60 dark:border-slate-700/60">
                        7 Hari
                    </span>
                </div>

                <?php if (!$has_productivity_activity): ?>
                <!-- Compact & Balanced Empty State -->
                <div class="p-6 md:p-7 text-center flex flex-col items-center justify-center min-h-[220px]">
                    <div class="w-12 h-12 rounded-2xl bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 flex items-center justify-center mb-2.5 border border-indigo-100 dark:border-indigo-900/40 shadow-xs">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                    </div>
                    <h4 class="text-xs font-black text-slate-800 dark:text-slate-200 mb-1">Belum Ada Riwayat Penyelesaian</h4>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 max-w-sm mb-3.5 leading-relaxed font-medium">
                        Grafik tren akan otomatis aktif setelah Anda menuntaskan agenda tugas harian di Kalender atau Proyek.
                    </p>
                    <a href="?page=calendar" class="px-3.5 py-2 rounded-xl bg-[#1E5CE6] hover:bg-[#1749B8] text-white text-xs font-bold transition-all shadow-md shadow-blue-600/20 flex items-center gap-1.5 active:scale-95">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                        <span>Buka Kalender Tugas &rarr;</span>
                    </a>
                </div>
                <?php else: ?>
                <div class="chart-container">
                    <canvas id="productivityChart"></canvas>
                </div>
                <?php endif; ?>
            </div>

            <!-- 2. AKTIVITAS TERKINI (Live Activity Feed Widget with Dynamic Soft Badges) -->
            <div class="glass-surface overflow-hidden">
                <div class="d-section-head">
                    <div class="flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                        <h3 class="text-sm font-extrabold text-slate-900 dark:text-white">Aktivitas Terkini</h3>
                    </div>
                    <a href="?page=activities" class="text-xs font-bold text-[#1E5CE6] hover:text-[#1749B8] flex items-center gap-1">
                        Semua Log &rarr;
                    </a>
                </div>
                <?php if (empty($dash_recent_activities)): ?>
                <div class="p-6 text-center text-slate-500 dark:text-slate-400 text-xs font-semibold">
                    Belum ada riwayat aktivitas terbaru.
                </div>
                <?php else: ?>
                <div class="divide-y divide-slate-100 dark:divide-slate-800/80">
                    <?php foreach($dash_recent_activities as $act): 
                        $tType = strtolower($act['target_type'] ?? '');
                        if (str_contains($tType, 'auth') || str_contains($tType, 'login')) {
                            $badgeColor = 'bg-amber-50 text-amber-600 border-amber-200/50';
                            $icon = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>';
                        } elseif (str_contains($tType, 'doc') || str_contains($tType, 'file')) {
                            $badgeColor = 'bg-sky-50 text-sky-600 border-sky-200/50';
                            $icon = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/></svg>';
                        } elseif (str_contains($tType, 'todo') || str_contains($tType, 'task')) {
                            $badgeColor = 'bg-emerald-50 text-emerald-600 border-emerald-200/50';
                            $icon = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>';
                        } else {
                            $badgeColor = 'bg-blue-50 text-[#1E5CE6] border-blue-200/50';
                            $icon = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>';
                        }
                    ?>
                    <div class="p-3.5 flex items-start gap-3 hover:bg-slate-50/70 dark:hover:bg-slate-800/40 transition-colors">
                        <div class="w-8 h-8 rounded-lg border <?php echo $badgeColor; ?> flex items-center justify-center shrink-0 mt-0.5">
                            <?php echo $icon; ?>
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-[12.5px] font-semibold text-slate-800 dark:text-slate-200 leading-snug">
                                <?php echo formatActivityAction($act['action']); ?>
                            </p>
                            <!-- Clear separated actor & time with middle dot -->
                            <div class="flex items-center gap-1.5 mt-1 text-[11px] text-slate-500 dark:text-slate-400 font-medium">
                                <span class="font-bold text-slate-700 dark:text-slate-300"><?php echo htmlspecialchars($act['display_name'] ?? 'Sistem'); ?></span>
                                <span class="text-slate-300 dark:text-slate-600">•</span>
                                <span class="text-slate-400 dark:text-slate-500"><?php echo dashTimeAgo($act['created_at']); ?></span>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>

            <!-- 3. Recent Notes -->
            <div class="glass-surface overflow-hidden">
                <div class="d-section-head">
                    <div class="flex items-center gap-2.5">
                        <div class="w-7 h-7 rounded-lg bg-violet-50 dark:bg-violet-950/60 text-violet-600 dark:text-violet-400 flex items-center justify-center border border-violet-100 dark:border-violet-900/50">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                        </div>
                        <h3 class="text-sm font-extrabold text-slate-900 dark:text-white">Catatan &amp; Ide Terbaru</h3>
                    </div>
                    <a href="?page=notes" class="p-1.5 flex items-center gap-1 font-bold text-xs text-[#1E5CE6] hover:text-[#1749B8]">Buka Semua &rarr;</a>
                </div>
                <?php if (empty($recent_notes)): ?>
                <div class="p-8 text-center">
                    <p class="text-slate-500 dark:text-slate-400 text-xs font-semibold">Belum ada catatan tersimpan.
                        <a href="?page=notes" class="text-[#1E5CE6] hover:text-[#1749B8] underline font-bold ml-1">Mulai Tulis</a>
                    </p>
                </div>
                <?php else: ?>
                <div class="p-4 sm:p-5 grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <?php foreach($recent_notes as $note): ?>
                    <a href="?page=notes" class="group flex flex-col justify-between p-4 rounded-xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-800/40 hover:bg-slate-50 dark:hover:bg-slate-800 hover:border-blue-300 hover:shadow-sm transition-all duration-200">
                        <div>
                            <div class="flex items-center justify-between gap-2 mb-2">
                                <span class="text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">
                                    <?php echo date('d M Y', strtotime($note['updated_at'])); ?>
                                </span>
                                <span class="w-1.5 h-1.5 rounded-full bg-violet-500"></span>
                            </div>
                            <h4 class="text-xs font-bold text-slate-900 dark:text-white group-hover:text-[#1E5CE6] transition-colors line-clamp-1 mb-1.5">
                                <?php echo htmlspecialchars($note['title']); ?>
                            </h4>
                            <p class="text-[11px] text-slate-600 dark:text-slate-400 line-clamp-2 leading-relaxed">
                                <?php echo htmlspecialchars(substr($note['content'], 0, 90)); ?>
                            </p>
                        </div>
                        <div class="mt-3 pt-2.5 border-t border-slate-200/60 dark:border-slate-700/60 flex items-center justify-between text-[11px] font-semibold text-slate-500 dark:text-slate-400 group-hover:text-[#1E5CE6]">
                            <span>Buka Catatan</span>
                            <svg class="w-3.5 h-3.5 group-hover:translate-x-0.5 transition-transform" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"/></svg>
                        </div>
                    </a>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>

        </div>

        <!-- RIGHT COLUMN (5 Cols: Tugas Mendatang, Aksi Cepat, Dokumen, Admin) -->
        <div class="lg:col-span-5 flex flex-col gap-6">

            <!-- 1. Upcoming Tasks (7 Days - High Prominence Priority List) -->
            <div class="glass-surface overflow-hidden">
                <div class="d-section-head">
                    <div class="flex items-center gap-2.5">
                        <div class="w-7 h-7 rounded-lg bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 flex items-center justify-center border border-indigo-100 dark:border-indigo-900/50">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                        </div>
                        <div>
                            <h3 class="text-sm font-extrabold text-slate-900 dark:text-white">Tugas Mendatang</h3>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400 font-medium mt-0.5">7 hari ke depan</p>
                        </div>
                    </div>
                    <a href="?page=calendar" class="p-1.5 flex items-center gap-1 font-bold text-xs text-[#1E5CE6] hover:text-[#1749B8]">Lihat Semua &rarr;</a>
                </div>
                <?php if (empty($upcoming_todos)): ?>
                <div class="p-8 text-center">
                    <div class="w-11 h-11 rounded-2xl bg-slate-100 dark:bg-slate-800 flex items-center justify-center mx-auto mb-2 text-slate-400">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                    </div>
                    <p class="text-slate-600 dark:text-slate-300 font-bold text-xs mb-1.5">Tidak ada tugas terjadwal untuk 7 hari mendatang.</p>
                    <a href="?page=calendar" class="text-[#1E5CE6] hover:text-[#1749B8] font-extrabold text-xs hover:underline">+ Buat Tugas Baru</a>
                </div>
                <?php else: ?>
                    <div class="divide-y divide-slate-100 dark:divide-slate-800/80">
                    <?php foreach($upcoming_todos as $todo):
                        $dl = (int)((strtotime($todo['todo_date']) - strtotime('today')) / 86400);
                        if ($dl === 0)      $badge = ['Hari Ini','text-red-700 bg-red-50 border-red-200/60'];
                        elseif ($dl === 1)  $badge = ['Besok','text-amber-700 bg-amber-50 border-amber-200/60'];
                        else               $badge = [$dl.' hari lagi','text-blue-700 bg-blue-50 border-blue-200/60'];
                    ?>
                    <div class="d-row">
                        <div class="w-8 h-8 rounded-lg flex-shrink-0 flex items-center justify-center border <?php echo $todo['completed'] ? 'bg-emerald-50 dark:bg-emerald-950/60 border-emerald-300 text-emerald-600' : 'bg-slate-100 dark:bg-slate-800 border-slate-200 dark:border-slate-700 text-slate-400'; ?>">
                            <?php if ($todo['completed']): ?>
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
                            <?php else: ?>
                                <div class="w-2 h-2 rounded-full bg-slate-400"></div>
                            <?php endif; ?>
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="font-extrabold text-[13px] text-slate-900 dark:text-white truncate <?php echo $todo['completed'] ? 'line-through opacity-60' : ''; ?>">
                                <?php echo htmlspecialchars($todo['title']); ?>
                            </p>
                            <p class="text-slate-500 dark:text-slate-400 text-[11px] font-semibold mt-0.5">
                                <?php echo date('d M Y', strtotime($todo['todo_date'])); ?>
                            </p>
                        </div>
                        <span class="text-[10px] font-black px-2 py-0.5 rounded-lg border <?php echo $badge[1]; ?>">
                            <?php echo $badge[0]; ?>
                        </span>
                    </div>
                    <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- 2. Aksi Cepat (Compact 3-Column Tile Grid to Optimize Vertical Space) -->
            <div class="glass-surface overflow-hidden">
                <div class="d-section-head">
                    <h3 class="text-sm font-extrabold text-slate-900 dark:text-white">Aksi Cepat</h3>
                    <span class="text-[11px] font-semibold text-slate-400">Pintasan Kerja</span>
                </div>
                <div class="p-3.5 grid grid-cols-3 gap-2.5">
                    <a href="?page=calendar" class="quick-action-btn flex flex-col items-center justify-center p-3 rounded-2xl bg-slate-50 dark:bg-slate-800/60 hover:bg-blue-50/70 dark:hover:bg-blue-950/40 border border-slate-200/80 dark:border-slate-700/60 hover:border-blue-300 dark:hover:border-blue-500/50 text-center transition-all group">
                        <div class="w-9 h-9 rounded-xl bg-blue-100/80 dark:bg-blue-900/50 text-[#1E5CE6] dark:text-blue-400 flex items-center justify-center mb-1.5 group-hover:scale-110 transition-transform">
                            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                        </div>
                        <span class="text-xs font-bold text-slate-800 dark:text-slate-200 group-hover:text-[#1E5CE6] dark:group-hover:text-blue-400 transition-colors">Tugas Baru</span>
                        <span class="text-[10px] text-slate-400 mt-0.5">Jadwal</span>
                    </a>

                    <a href="?page=notes" class="quick-action-btn flex flex-col items-center justify-center p-3 rounded-2xl bg-slate-50 dark:bg-slate-800/60 hover:bg-violet-50/70 dark:hover:bg-violet-950/40 border border-slate-200/80 dark:border-slate-700/60 hover:border-violet-300 dark:hover:border-violet-500/50 text-center transition-all group">
                        <div class="w-9 h-9 rounded-xl bg-violet-100/80 dark:bg-violet-900/50 text-violet-600 dark:text-violet-400 flex items-center justify-center mb-1.5 group-hover:scale-110 transition-transform">
                            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                        </div>
                        <span class="text-xs font-bold text-slate-800 dark:text-slate-200 group-hover:text-violet-600 dark:group-hover:text-violet-400 transition-colors">Tulis Catatan</span>
                        <span class="text-[10px] text-slate-400 mt-0.5">Ide &amp; Teks</span>
                    </a>

                    <a href="?page=documents" class="quick-action-btn flex flex-col items-center justify-center p-3 rounded-2xl bg-slate-50 dark:bg-slate-800/60 hover:bg-sky-50/70 dark:hover:bg-sky-950/40 border border-slate-200/80 dark:border-slate-700/60 hover:border-sky-300 dark:hover:border-sky-500/50 text-center transition-all group">
                        <div class="w-9 h-9 rounded-xl bg-sky-100/80 dark:bg-sky-900/50 text-sky-600 dark:text-sky-400 flex items-center justify-center mb-1.5 group-hover:scale-110 transition-transform">
                            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
                        </div>
                        <span class="text-xs font-bold text-slate-800 dark:text-slate-200 group-hover:text-sky-600 dark:group-hover:text-sky-400 transition-colors">Unggah Arsip</span>
                        <span class="text-[10px] text-slate-400 mt-0.5">Berkas</span>
                    </a>
                </div>
            </div>

            <!-- 2.5 Beban Kerja & Progres per Tag -->
            <div class="glass-surface overflow-hidden">
                <div class="d-section-head">
                    <div class="flex items-center gap-2">
                        <h3 class="text-sm font-extrabold text-slate-900 dark:text-white">Progres per Tag</h3>
                    </div>
                    <a href="<?php echo route('projects'); ?>" class="text-xs font-bold text-[#1E5CE6] hover:text-[#1749B8]">Buka Kanban &rarr;</a>
                </div>
                <?php if (empty($dash_tag_summary)): ?>
                <div class="p-6 text-center">
                    <p class="text-slate-500 dark:text-slate-400 text-xs font-semibold">Belum ada tugas yang dikelompokkan dengan tag.</p>
                </div>
                <?php else: ?>
                <div class="p-4 space-y-3">
                    <?php foreach ($dash_tag_summary as $ts):
                        $tTotal = (int)$ts['total_cnt'];
                        $tDone  = (int)$ts['done_cnt'];
                        $tPct   = $tTotal > 0 ? round(($tDone / $tTotal) * 100) : 0;
                        $isFull = ($tTotal > 0 && $tDone === $tTotal);
                    ?>
                    <a href="<?php echo route('projects'); ?>" class="block p-3 rounded-2xl bg-slate-50/80 dark:bg-slate-800/50 hover:bg-blue-50/50 dark:hover:bg-slate-800 border border-slate-200/70 dark:border-slate-700/70 transition-all group">
                        <div class="flex items-center justify-between gap-2 mb-1.5">
                            <span class="text-xs font-extrabold text-slate-800 dark:text-slate-100 group-hover:text-[#1E5CE6] dark:group-hover:text-blue-400 truncate">
                                <?php echo $ts['tag_name'] === 'Tanpa Tag' ? 'Tanpa Tag' : '# ' . htmlspecialchars($ts['tag_name']); ?>
                            </span>
                            <span class="text-[11px] font-bold font-mono <?php echo $isFull ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-500 dark:text-slate-400'; ?> shrink-0">
                                <?php echo $tDone; ?>/<?php echo $tTotal; ?> (<?php echo $tPct; ?>%)
                            </span>
                        </div>
                        <div class="w-full h-1.5 bg-slate-200/80 dark:bg-slate-700 rounded-full overflow-hidden">
                            <div class="h-full rounded-full transition-all duration-500 <?php echo $isFull ? 'bg-emerald-500' : 'bg-[#1E5CE6]'; ?>" style="width: <?php echo $tPct; ?>%;"></div>
                        </div>
                    </a>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>

            <!-- 3. Recent Docs (With Specific File Type Icons) -->
            <div class="glass-surface overflow-hidden">
                <div class="d-section-head">
                    <h3 class="text-sm font-extrabold text-slate-900 dark:text-white">Dokumen Terbaru</h3>
                    <a href="?page=documents" class="text-xs font-bold text-[#1E5CE6] hover:text-[#1749B8]">Lihat Semua &rarr;</a>
                </div>
                <?php if (empty($recent_docs)): ?>
                <div class="p-6 text-center">
                    <p class="text-slate-500 dark:text-slate-400 text-xs font-semibold">Belum ada dokumen tersimpan.</p>
                </div>
                <?php else: ?>
                    <div class="divide-y divide-slate-100 dark:divide-slate-800/80">
                    <?php foreach($recent_docs as $doc): 
                        $docType = dashDocTypeInfo($doc['name']);
                    ?>
                    <div class="d-row">
                        <div class="w-8 h-8 rounded-lg border flex-shrink-0 flex items-center justify-center font-black text-[9px] tracking-wider <?php echo $docType[1]; ?>">
                            <?php echo $docType[0]; ?>
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="font-extrabold text-slate-900 dark:text-white text-[12.5px] truncate"><?php echo htmlspecialchars($doc['name']); ?></p>
                            <p class="text-slate-500 dark:text-slate-400 text-[11px] font-semibold mt-0.5"><?php echo date('d M Y', strtotime($doc['upload_date'])); ?></p>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- 4. Admin Stats -->
            <?php if ($admin_stats): ?>
            <div class="bg-gradient-to-br from-slate-900 to-indigo-950 text-white rounded-3xl p-6 relative overflow-hidden border border-indigo-900/50 shadow-xl">
                <div class="absolute -bottom-10 -right-10 w-40 h-40 bg-indigo-500/10 rounded-full blur-2xl pointer-events-none"></div>
                <div class="relative z-10">
                    <h3 class="text-white text-sm font-extrabold mb-4 flex items-center gap-2">
                        <span class="w-7 h-7 rounded-lg bg-indigo-500/20 border border-indigo-400/20 flex items-center justify-center text-indigo-300">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                        </span>
                        Statistik TaskFlow Pro
                    </h3>
                    <?php foreach([
                        ['Total Pengguna Terdaftar', $admin_stats['total_users']],
                        ['Administrator',           $admin_stats['admin_users']],
                        ['Total Tugas Sistem',      $admin_stats['total_system_todos']],
                        ['Total Catatan Tim',       $admin_stats['total_system_notes']],
                        ['Total File Dokumen',      $admin_stats['total_system_docs']],
                    ] as $r): ?>
                    <div class="flex justify-between items-center py-2.5 border-b border-white/10 text-xs">
                        <span class="text-slate-300 font-semibold"><?php echo $r[0]; ?></span>
                        <span class="text-white font-black text-sm"><?php echo $r[1]; ?></span>
                    </div>
                    <?php endforeach; ?>
                    <a href="?page=admin"
                       class="mt-5 min-h-[42px] flex items-center justify-center rounded-xl font-bold text-xs text-white bg-[#1E5CE6] hover:bg-[#1749B8] transition-colors shadow-lg shadow-blue-600/30">
                        Kelola Pengguna Sistem &rarr;
                    </a>
                </div>
            </div>
            <?php endif; ?>

        </div>
    </div>
</div>

<script>
(function() {
    // Number count-up animation
    var counters = document.querySelectorAll('.counter-value');
    counters.forEach(function(counter) {
        var target = parseInt(counter.getAttribute('data-target'), 10) || 0;
        if (target === 0) {
            counter.innerText = '0';
            return;
        }
        var count = 0;
        var duration = 250; // ms (snappy count-up)
        var stepTime = Math.max(12, Math.floor(duration / target));
        var increment = target > 50 ? Math.ceil(target / 40) : 1;

        var timer = setInterval(function() {
            count += increment;
            if (count >= target) {
                counter.innerText = target;
                clearInterval(timer);
            } else {
                counter.innerText = count;
            }
        }, stepTime);
    });

    // Chart.js initialization (only if has activity)
    <?php if ($has_productivity_activity): ?>
    var labelsData = <?php echo json_encode($labels); ?>;
    var todosData = <?php echo json_encode($productivity_data); ?>;

    var chartCanvas = document.getElementById('productivityChart');
    if (chartCanvas) {
        var ctx = chartCanvas.getContext('2d');
        
        if (window.taskflowProductivityChart) {
            window.taskflowProductivityChart.destroy();
        }

        var grad = ctx.createLinearGradient(0, 0, 0, 200);
        grad.addColorStop(0, 'rgba(99, 102, 241, 0.28)');
        grad.addColorStop(1, 'rgba(99, 102, 241, 0.00)');

        window.taskflowProductivityChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: labelsData,
                datasets: [
                    {
                        label: 'Tugas Selesai',
                        data: todosData,
                        borderColor: '#4f46e5',
                        backgroundColor: grad,
                        borderWidth: 2.8,
                        tension: 0.38,
                        fill: true,
                        pointBackgroundColor: '#ffffff',
                        pointBorderColor: '#4f46e5',
                        pointBorderWidth: 2.5,
                        pointRadius: 4.5,
                        pointHoverRadius: 7,
                        pointHoverBackgroundColor: '#4f46e5',
                        pointHoverBorderColor: '#ffffff',
                        pointHoverBorderWidth: 2
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: { duration: 350 },
                plugins: {
                    legend: { 
                        display: true,
                        position: 'top',
                        labels: {
                            boxWidth: 12,
                            padding: 12,
                            font: { size: 11, weight: '700' },
                            color: '#475569'
                        }
                    },
                    tooltip: {
                        padding: 10,
                        cornerRadius: 10,
                        boxPadding: 6
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            stepSize: 1,
                            color: '#64748b',
                            font: { size: 11, weight: '600' }
                        },
                        grid: {
                            color: 'rgba(226, 232, 240, 0.6)'
                        }
                    },
                    x: {
                        ticks: {
                            color: '#475569',
                            font: { size: 11, weight: '600' }
                        },
                        grid: { display: false }
                    }
                }
            }
        });
    }
    <?php endif; ?>
})();
</script>

<?php
// Tích hợp FOV vào hệ thống qr.foto.vn
require_once '../config/session.php';
header('Content-Type: text/html; charset=utf-8');
require_once '../config/database.php';
require_once '../api/utils.php';

$db = getDB();
$siteSettings = getSiteSettings($db);
$siteFont = $siteSettings['site_font'] ?: 'Inter';

$fovTitle = $siteSettings['fov_title'] ?? 'Công cụ tính khoảng cách & góc nhìn (FOV) cho Photobooth';
$fovFooter = $siteSettings['fov_footer'] ?? '';
?>
<!DOCTYPE html>
<html lang="vi" data-theme="<?= htmlspecialchars($_COOKIE['theme'] ?? 'dark') ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($fovTitle) ?></title>
    <?php if(!empty($siteSettings['site_favicon'])): ?>
    <link rel="icon" href="../<?= htmlspecialchars($siteSettings['site_favicon']) ?>">
    <?php endif; ?>
    <link href="https://fonts.googleapis.com/css2?family=<?= urlencode($siteFont) ?>:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
    <script src="https://cdn.jsdelivr.net/npm/easyqrcodejs@4.6.1/dist/easy.qrcode.min.js"></script>
    <style>
        body, .btn, textarea, input, button, select {
            font-family: '<?= htmlspecialchars($siteFont) ?>', sans-serif !important;
        }
        /* Override FOV container to fit with qr.foto.vn layout */
        .fov-wrapper {
            max-width: 1200px;
            margin: 0 auto;
            width: 100%;
        }
        main.fov-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 2rem;
            margin-top: 20px;
        }
        @media (min-width: 900px) {
            main.fov-grid {
                grid-template-columns: 350px 1fr;
            }
        }
        .html-content {
            line-height: 1.6;
        }
    </style>
</head>
<body>
    <div class="app-container">
        <!-- Header -->
        <header class="glass-header" style="flex-wrap: wrap; gap: 15px;">
            <div style="display: flex; align-items: center; justify-content: space-between; width: 100%;">
                <div style="display: flex; flex-direction: column;">
                    <?php if(!empty($siteSettings['site_logo'])): ?>
                        <a href="../index.php" style="text-decoration:none;"><div class="logo"><img src="../<?= htmlspecialchars($siteSettings['site_logo']) ?>" alt="Logo" style="max-height: 40px; display: block;"></div></a>
                    <?php else: ?>
                        <a href="../index.php" style="text-decoration:none; color:inherit;"><div class="logo" style="white-space: nowrap;">QR<span style="display:inline !important; color:inherit;">.foto.vn</span></div></a>
                    <?php endif; ?>
                    <?php $tagline = $siteSettings['site_tagline'] ?? 'tạo chia sẻ note/QR code siêu tốc'; ?>
                    <?php if(!empty($tagline)): ?>
                        <div style="font-size: 0.75rem; color: var(--text-muted); margin-top: 2px; font-weight: normal; line-height: 1.2; text-align: left; padding-left: 2px;"><?= htmlspecialchars($tagline) ?></div>
                    <?php endif; ?>
                </div>
                
                <div class="actions">
                    <button id="themeToggleBtn" class="btn btn-ghost" title="Chuyển giao diện Sáng/Tối" style="font-size: 1.2rem; padding: 4px 8px;">🌓</button>
                    <a href="../index.php" class="btn btn-outline">Về Trang chủ</a>
                    <?php if(isset($_SESSION['user_id'])): ?>
                        <span class="btn btn-ghost" style="cursor:default; padding: 8px 4px; font-weight:bold; color:var(--primary);">👤 <?= htmlspecialchars(mb_substr(getCurrentUsername(), 0, 5)) ?></span>
                        <?php if(getCurrentUserRole() === 'admin'): ?>
                            <a href="../admin.php" class="btn btn-ghost text-red">Admin Panel</a>
                        <?php else: ?>
                            <a href="../dashboard.php" class="btn btn-ghost">Dashboard</a>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </header>

        <main class="editor-container" style="padding: 20px;">
            <div class="fov-wrapper">
                <div style="text-align: center; margin-bottom: 20px;">
                    <h1 style="font-size: 1.8rem; margin-bottom: 10px; color: var(--primary);"><?= htmlspecialchars($fovTitle) ?></h1>
                </div>

                <!-- Thanh chia sẻ setup -->
                <div class="glass-panel" style="padding:16px; margin-bottom:20px;">
                    <div style="font-weight:600; margin-bottom:12px;">🔗 Chia sẻ setup</div>
                    <!-- Cách 1: link đầy đủ (chứa trực tiếp thông số) -->
                    <div style="display:flex; flex-wrap:wrap; gap:8px; align-items:center; margin-bottom:10px;">
                        <span style="font-size:0.85rem; color:var(--text-muted); width:110px;">Link đầy đủ:</span>
                        <input type="text" id="shareLinkInput" readonly title="Đường dẫn chứa toàn bộ thông số bạn đang chỉnh"
                               style="flex:1; min-width:180px; padding:9px 12px; border-radius:8px; border:1px solid var(--border-strong); background:var(--surface-2); color:var(--text-main); font-size:0.85rem;">
                        <button type="button" id="btnCopyShare" class="btn btn-outline">📋 Copy</button>
                    </div>
                    <!-- Cách 2: link rút gọn (trỏ về link đầy đủ) -->
                    <div style="display:flex; flex-wrap:wrap; gap:8px; align-items:center;">
                        <span style="font-size:0.85rem; color:var(--text-muted); width:110px;">Link rút gọn:</span>
                        <input type="text" id="shortLinkInput" readonly placeholder="Bấm &ldquo;Tạo link gọn&rdquo; để rút gọn URL…"
                               style="flex:1; min-width:180px; padding:9px 12px; border-radius:8px; border:1px solid var(--border-strong); background:var(--surface-2); color:var(--text-main); font-size:0.85rem;">
                        <button type="button" id="btnMakeShort" class="btn btn-primary">✨ Tạo link gọn</button>
                        <button type="button" id="btnCopyShort" class="btn btn-outline" style="display:none;">📋 Copy</button>
                        <button type="button" id="btnQrShare" class="btn btn-outline">🔳 QR</button>
                    </div>
                </div>

                <main class="fov-grid">
                    <section class="control-panel card glass-panel">
                        <h2>Thông số Setup</h2>
                        <form id="fov-form">
                            <div class="form-group">
                                <label for="sensor-size">Kích thước cảm biến (Sensor Size)</label>
                                <select id="sensor-size">
                                    <option value="fullframe" data-width="36" data-height="24" selected>Full-frame (36mm x 24mm)</option>
                                    <option value="apsc" data-width="23.6" data-height="15.6">Crop APS-C (23.6mm x 15.6mm)</option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="focal-length">Tiêu cự (Focal Length - mm)</label>
                                <input type="number" id="focal-length" value="24" min="1" step="1">
                            </div>

                            <div class="form-group">
                                <label for="camera-orientation">Hướng máy ảnh (Orientation)</label>
                                <select id="camera-orientation">
                                    <option value="landscape" selected>Ngang (Landscape)</option>
                                    <option value="portrait">Dọc (Portrait)</option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="aspect-ratio">Tỉ lệ khung hình (Aspect Ratio)</label>
                                <select id="aspect-ratio">
                                    <option value="native" selected>Gốc cảm biến (Native)</option>
                                    <option value="16/9">16:9</option>
                                    <option value="4/3">4:3</option>
                                    <option value="1/1">1:1</option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="backdrop-width">Chiều rộng Backdrop (m)</label>
                                <input type="number" id="backdrop-width" value="3.0" min="0.1" step="0.1">
                            </div>

                            <div class="form-group">
                                <label for="backdrop-height">Chiều cao Backdrop (m)</label>
                                <input type="number" id="backdrop-height" value="3.0" min="0.1" step="0.1">
                            </div>

                            <div class="form-group">
                                <label for="camera-height">Chiều cao đặt máy ảnh (m)</label>
                                <input type="number" id="camera-height" value="1.3" min="0.1" step="0.1">
                            </div>

                            <div class="form-group">
                                <label for="camera-tilt">Độ nghiêng máy ảnh (Tilt - Độ)</label>
                                <div style="display: flex; gap: 10px; align-items: center;">
                                    <input type="range" id="camera-tilt-slider" min="-45" max="90" value="0" step="1" style="flex: 1;">
                                    <input type="number" id="camera-tilt" value="0" min="-90" max="90" step="1" style="width: 80px;">
                                </div>
                                <small style="color: var(--text-muted); display: block; margin-top: 5px;">0°: Nhìn ngang | &gt; 0°: Cúi xuống | &lt; 0°: Ngửa lên</small>
                            </div>

                            <div class="form-group">
                                <label>Chế độ tính toán</label>
                                <div style="display: flex; gap: 15px; margin-top: 5px; flex-wrap: wrap;">
                                    <label style="font-weight: normal; cursor: pointer; display: flex; align-items: center; gap: 5px;">
                                        <input type="radio" name="dist-mode" value="auto" checked> Tìm khoảng cách tối ưu
                                    </label>
                                    <label style="font-weight: normal; cursor: pointer; display: flex; align-items: center; gap: 5px;">
                                        <input type="radio" name="dist-mode" value="manual"> Thử khoảng cách cố định
                                    </label>
                                </div>
                            </div>

                            <div class="form-group" id="manual-dist-group" style="display: none; background: rgba(0,0,0,0.02); padding: 10px; border-radius: 6px; border: 1px dashed var(--glass-border);">
                                <label for="manual-distance">Khoảng cách thử nghiệm (m)</label>
                                <input type="number" id="manual-distance" value="2.5" min="0.1" step="0.1">
                                <small style="color: var(--text-muted); display: block; margin-top: 5px;">Canvas sẽ hiển thị vùng camera nhìn thấy tại khoảng cách này.</small>
                            </div>
                        </form>
                    </section>

                    <section class="results-area card glass-panel">
                        <h2>Kết Quả Tính Toán</h2>
                        
                        <div class="result-cards" id="result-cards-auto">
                            <div class="result-card primary">
                                <h3>Khoảng cách lý thuyết</h3>
                                <p class="result-value"><span id="res-theoretical">0.00</span> m</p>
                            </div>
                            
                            <div class="result-card success">
                                <h3>Khoảng cách thực tế an toàn</h3>
                                <p class="result-value"><span id="res-practical">0.00</span> m</p>
                                <p class="result-note" id="res-auto-note">(Đã cộng thêm 0.5m dư dả)</p>
                            </div>
                        </div>

                        <div class="result-cards" id="result-cards-manual" style="display: none;">
                            <div class="result-card primary">
                                <h3>Bề ngang chụp được</h3>
                                <p class="result-value"><span id="res-vis-width">0.00</span> m</p>
                            </div>
                            
                            <div class="result-card success">
                                <h3>Bề dọc chụp được</h3>
                                <p class="result-value"><span id="res-vis-height">0.00</span> m</p>
                                <p class="result-note" id="res-vis-note"></p>
                            </div>
                        </div>

                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1.5rem;">
                            <div class="canvas-container" style="background: var(--glass-bg); border-color: var(--glass-border); margin-top: 0;">
                                <h3>Nhìn từ cạnh bên (Side View)</h3>
                                <canvas id="visualizer-canvas" style="background: rgba(0,0,0,0.02);"></canvas>
                            </div>
                            <div class="canvas-container" style="background: var(--glass-bg); border-color: var(--glass-border); margin-top: 0;">
                                <h3>Nhìn từ chính diện (Front View)</h3>
                                <canvas id="front-view-canvas" style="background: rgba(0,0,0,0.02);"></canvas>
                            </div>
                        </div>
                    </section>
                </main>

                <?php if(!empty($fovFooter)): ?>
                <div class="html-content page-footer-area glass-panel" style="margin-top: 30px; padding: 20px;">
                    <?= $fovFooter ?>
                </div>
                <?php endif; ?>

            </div>
        </main>
        
        <?php if(!empty($siteSettings['site_footer'])): 
            // Sửa các đường dẫn tương đối để chúng trỏ về thư mục gốc khi hiển thị trong subfolder FOV
            $footerHtml = $siteSettings['site_footer'];
            $footerHtml = str_replace('src="uploads/', 'src="../uploads/', $footerHtml);
            $footerHtml = str_replace("src='uploads/", "src='../uploads/", $footerHtml);
        ?>
        <footer style="margin-top: 20px; padding: 20px; border-top: 1px solid var(--glass-border); text-align: center; color: var(--text-muted); font-size: 0.9rem; background: var(--glass-bg);">
            <?= $footerHtml ?>
        </footer>
        <?php endif; ?>

    </div>

    <!-- Modal QR cho link chia sẻ setup -->
    <div id="fovQrModal" class="modal hidden">
        <div class="modal-content" style="max-width:340px;">
            <span class="close" onclick="document.getElementById('fovQrModal').classList.add('hidden')">&times;</span>
            <h3 style="margin-bottom:14px;">Quét để mở setup này</h3>
            <div id="fovQrBox" style="display:flex; justify-content:center;"></div>
            <p id="fovQrUrl" style="margin-top:12px; font-size:0.78rem; color:var(--text-muted); word-break:break-all;"></p>
        </div>
    </div>

    <script>window.FOV_CSRF = "<?= generateCsrfToken() ?>";</script>
    <script src="script.js?v=<?= filemtime(__DIR__ . '/script.js') ?>"></script>
    <script>
    // Theme Toggle Logic
    const themeToggleBtn = document.getElementById('themeToggleBtn');
    if (themeToggleBtn) {
        themeToggleBtn.addEventListener('click', () => {
            const currentTheme = document.documentElement.getAttribute('data-theme');
            const newTheme = currentTheme === 'light' ? 'dark' : 'light';
            document.documentElement.setAttribute('data-theme', newTheme);
            document.cookie = "theme=" + newTheme + "; path=/; max-age=31536000";
            localStorage.setItem('theme', newTheme);
        });
    }
    </script>
</body>
</html>

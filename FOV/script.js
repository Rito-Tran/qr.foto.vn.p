document.addEventListener("DOMContentLoaded", () => {
    // Elements
    const sensorSelect = document.getElementById("sensor-size");
    const focalLengthInput = document.getElementById("focal-length");
    const backdropWidthInput = document.getElementById("backdrop-width");
    const backdropHeightInput = document.getElementById("backdrop-height");
    const cameraHeightInput = document.getElementById("camera-height");
    const cameraOrientationSelect = document.getElementById("camera-orientation");
    const aspectRatioSelect = document.getElementById("aspect-ratio");
    const tiltSlider = document.getElementById("camera-tilt-slider");
    const tiltInput = document.getElementById("camera-tilt");
    const distModeRadios = document.getElementsByName("dist-mode");
    const manualDistGroup = document.getElementById("manual-dist-group");
    const manualDistInput = document.getElementById("manual-distance");
    
    const resCardsAuto = document.getElementById("result-cards-auto");
    const resCardsManual = document.getElementById("result-cards-manual");
    const resTheoretical = document.getElementById("res-theoretical");
    const resPractical = document.getElementById("res-practical");
    const resAutoNote = document.getElementById("res-auto-note");
    
    const resVisWidth = document.getElementById("res-vis-width");
    const resVisHeight = document.getElementById("res-vis-height");
    const resVisNote = document.getElementById("res-vis-note");
    
    const canvas = document.getElementById("visualizer-canvas");
    const ctx = canvas.getContext("2d");
    
    const frontCanvas = document.getElementById("front-view-canvas");
    const frontCtx = frontCanvas.getContext("2d");

    // ===== Chia sẻ setup qua URL =====
    const shareLinkInput = document.getElementById("shareLinkInput");
    const shortLinkInput = document.getElementById("shortLinkInput");
    const btnCopyShare = document.getElementById("btnCopyShare");
    const btnCopyShort = document.getElementById("btnCopyShort");
    const btnMakeShort = document.getElementById("btnMakeShort");
    const btnQrShare = document.getElementById("btnQrShare");
    let shortCache = { paramUrl: "", shortUrl: "" }; // nhớ link gọn đã tạo để tránh tạo trùng

    // Tạo URL mang toàn bộ thông số đang chỉnh
    function buildShareURL() {
        const base = window.location.origin + window.location.pathname;
        const p = new URLSearchParams();
        p.set("s", sensorSelect.value);
        p.set("f", focalLengthInput.value);
        p.set("o", cameraOrientationSelect.value);
        p.set("ar", aspectRatioSelect.value);
        p.set("bw", backdropWidthInput.value);
        p.set("bh", backdropHeightInput.value);
        p.set("ch", cameraHeightInput.value);
        p.set("t", tiltInput.value);
        const mode = document.querySelector('input[name="dist-mode"]:checked').value;
        p.set("m", mode);
        if (mode === "manual") p.set("md", manualDistInput.value);
        return base + "?" + p.toString();
    }

    function updateShareLink() {
        const url = buildShareURL();
        if (shareLinkInput) shareLinkInput.value = url;
        // Thông số đổi khác link gọn đã tạo => link gọn cũ không còn đúng, reset đi
        if (shortCache.shortUrl && shortCache.paramUrl !== url) {
            shortCache = { paramUrl: "", shortUrl: "" };
            if (shortLinkInput) shortLinkInput.value = "";
            if (btnCopyShort) btnCopyShort.style.display = "none";
        }
    }

    // Đọc thông số từ URL (nếu có) và điền vào form
    function applyParamsFromURL() {
        const p = new URLSearchParams(window.location.search);
        if ([...p.keys()].length === 0) return;
        const set = (el, key) => { if (el && p.has(key)) el.value = p.get(key); };
        set(sensorSelect, "s");
        set(focalLengthInput, "f");
        set(cameraOrientationSelect, "o");
        set(aspectRatioSelect, "ar");
        set(backdropWidthInput, "bw");
        set(backdropHeightInput, "bh");
        set(cameraHeightInput, "ch");
        if (p.has("t")) { tiltInput.value = p.get("t"); tiltSlider.value = p.get("t"); }
        if (p.has("m")) {
            const mode = p.get("m") === "manual" ? "manual" : "auto";
            const radio = document.querySelector(`input[name="dist-mode"][value="${mode}"]`);
            if (radio) radio.checked = true;
            if (mode === "manual") {
                if (p.has("md")) manualDistInput.value = p.get("md");
                manualDistGroup.style.display = "block";
                resCardsAuto.style.display = "none";
                resCardsManual.style.display = "grid";
            }
        }
    }

    function copyText(text) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text);
        }
        const ta = document.createElement("textarea");
        ta.value = text; ta.style.position = "fixed"; ta.style.opacity = "0";
        document.body.appendChild(ta); ta.select();
        try { document.execCommand("copy"); } catch (e) {}
        document.body.removeChild(ta);
        return Promise.resolve();
    }

    function flashBtn(btn, text) {
        const old = btn.innerHTML;
        btn.innerHTML = text;
        setTimeout(() => { btn.innerHTML = old; }, 1500);
    }

    // Gọi API rút gọn sẵn có để tạo link gọn trỏ về link đầy đủ (có cache tránh tạo trùng)
    async function makeShortLink() {
        const paramUrl = buildShareURL();
        if (shortCache.shortUrl && shortCache.paramUrl === paramUrl) return shortCache.shortUrl;
        const oldLabel = btnMakeShort ? btnMakeShort.innerHTML : "";
        if (btnMakeShort) { btnMakeShort.innerHTML = "⏳ Đang tạo..."; btnMakeShort.disabled = true; }
        try {
            const res = await fetch("../api/shorten.php", {
                method: "POST",
                headers: { "Content-Type": "application/json" },
                body: JSON.stringify({ original_url: paramUrl, csrf_token: window.FOV_CSRF || "" })
            });
            const data = await res.json();
            if (data && data.success && data.short_url) {
                shortCache = { paramUrl: paramUrl, shortUrl: data.short_url };
                if (shortLinkInput) shortLinkInput.value = data.short_url;
                if (btnCopyShort) btnCopyShort.style.display = "";
                return data.short_url;
            }
            alert((data && data.message) || "Không tạo được link rút gọn.");
            return null;
        } catch (e) {
            alert("Lỗi kết nối khi tạo link rút gọn.");
            return null;
        } finally {
            if (btnMakeShort) { btnMakeShort.innerHTML = oldLabel; btnMakeShort.disabled = false; }
        }
    }

    function showQr(url) {
        const box = document.getElementById("fovQrBox");
        box.innerHTML = "";
        if (typeof QRCode !== "undefined") {
            new QRCode(box, { text: url, width: 220, height: 220, correctLevel: QRCode.CorrectLevel.M });
        }
        document.getElementById("fovQrUrl").textContent = url;
        document.getElementById("fovQrModal").classList.remove("hidden");
    }

    if (btnCopyShare) {
        btnCopyShare.addEventListener("click", () => copyText(buildShareURL()).then(() => flashBtn(btnCopyShare, "✓ Đã copy")));
    }
    if (btnMakeShort) {
        btnMakeShort.addEventListener("click", makeShortLink);
    }
    if (btnCopyShort) {
        btnCopyShort.addEventListener("click", () => {
            if (shortCache.shortUrl) copyText(shortCache.shortUrl).then(() => flashBtn(btnCopyShort, "✓ Đã copy"));
        });
    }
    if (btnQrShare) {
        btnQrShare.addEventListener("click", async () => {
            const paramUrl = buildShareURL();
            // Ưu tiên QR cho link rút gọn: chưa có (hoặc đã cũ) thì tự tạo trước
            let url = (shortCache.shortUrl && shortCache.paramUrl === paramUrl) ? shortCache.shortUrl : await makeShortLink();
            if (!url) url = paramUrl; // tạo gọn thất bại thì QR link đầy đủ
            showQr(url);
        });
    }

    // Add event listeners to trigger calculation on any change
    const inputs = [sensorSelect, focalLengthInput, cameraOrientationSelect, aspectRatioSelect, backdropWidthInput, backdropHeightInput, cameraHeightInput, tiltSlider, tiltInput, manualDistInput];
    inputs.forEach(input => {
        input.addEventListener("input", calculateAndDraw);
    });

    // Handle radio mode changes
    distModeRadios.forEach(r => r.addEventListener("change", () => {
        if (document.querySelector('input[name="dist-mode"]:checked').value === "manual") {
            manualDistGroup.style.display = "block";
            resCardsAuto.style.display = "none";
            resCardsManual.style.display = "grid";
        } else {
            manualDistGroup.style.display = "none";
            resCardsAuto.style.display = "grid";
            resCardsManual.style.display = "none";
        }
        calculateAndDraw();
    }));

    // Sync slider and input
    tiltSlider.addEventListener("input", (e) => {
        tiltInput.value = e.target.value;
    });
    tiltInput.addEventListener("input", (e) => {
        tiltSlider.value = e.target.value;
    });

    // Resize canvas correctly
    function resizeCanvas() {
        const container = canvas.parentElement;
        canvas.width = container.clientWidth - 32; // minus padding
        canvas.height = 400; // Fixed height
        
        if(frontCanvas) {
            const frontContainer = frontCanvas.parentElement;
            frontCanvas.width = frontContainer.clientWidth - 32;
            frontCanvas.height = 400;
        }
        
        calculateAndDraw();
    }
    
    window.addEventListener("resize", resizeCanvas);
    
    // Đọc thông số từ URL (link chia sẻ) rồi vẽ
    applyParamsFromURL();

    // Initial resize to setup canvas
    setTimeout(resizeCanvas, 0);

    // Vẽ lại khi chuyển Sáng/Tối để màu nhãn cập nhật ngay
    new MutationObserver(calculateAndDraw).observe(document.documentElement, {
        attributes: true,
        attributeFilter: ["data-theme"]
    });

    function calculateAndDraw() {
        updateShareLink();
        // --- 1. Gather Inputs ---
        const selectedOption = sensorSelect.options[sensorSelect.selectedIndex];
        const baseSensorWidth_mm = parseFloat(selectedOption.getAttribute("data-width"));
        const baseSensorHeight_mm = parseFloat(selectedOption.getAttribute("data-height"));
        
        // Apply Aspect Ratio Crop
        let effSensorW = baseSensorWidth_mm;
        let effSensorH = baseSensorHeight_mm;
        const ratioVal = aspectRatioSelect.value;
        if (ratioVal !== "native") {
            const parts = ratioVal.split("/");
            const targetRatio = parseFloat(parts[0]) / parseFloat(parts[1]);
            const baseRatio = baseSensorWidth_mm / baseSensorHeight_mm;
            
            if (targetRatio > baseRatio) {
                effSensorW = baseSensorWidth_mm;
                effSensorH = baseSensorWidth_mm / targetRatio;
            } else {
                effSensorH = baseSensorHeight_mm;
                effSensorW = baseSensorHeight_mm * targetRatio;
            }
        }
        
        // Apply Camera Orientation
        let sensorWidth_mm, sensorHeight_mm;
        if (cameraOrientationSelect.value === "portrait") {
            sensorWidth_mm = effSensorH;
            sensorHeight_mm = effSensorW;
        } else {
            sensorWidth_mm = effSensorW;
            sensorHeight_mm = effSensorH;
        }

        const f = parseFloat(focalLengthInput.value) || 24;
        
        const W_bd = parseFloat(backdropWidthInput.value) || 0;
        const H_bd = parseFloat(backdropHeightInput.value) || 0;
        const H_cam = parseFloat(cameraHeightInput.value) || 0;
        const tiltDeg = parseFloat(tiltInput.value) || 0;
        
        const isManual = document.querySelector('input[name="dist-mode"]:checked').value === "manual";
        const manualD = parseFloat(manualDistInput.value) || 2.5;

        if (f <= 0 || W_bd <= 0 || H_bd <= 0 || H_cam <= 0 || (isManual && manualD <= 0)) {
            return; // invalid inputs
        }

        // --- 2. Mathematical Logic (Dense Sweep Solver) ---
        const alpha = 2 * Math.atan(sensorHeight_mm / (2 * f));
        const beta = 2 * Math.atan(sensorWidth_mm / (2 * f));
        const tiltRad = tiltDeg * Math.PI / 180;

        const topVisionAngle = tiltRad - alpha / 2;
        const botVisionAngle = tiltRad + alpha / 2;

        if (!isManual) {
            let bestD_m = null;
            const maxSearchD = 100; // Search up to 100m
            const step = 0.01; // 1cm steps

            for (let d = 0.1; d <= maxSearchD; d += step) {
                // Angle to top of backdrop (positive is DOWN)
                const topBdAngle = Math.atan2(H_cam - H_bd, d);
                // Angle to bottom of backdrop (positive is DOWN)
                const botBdAngle = Math.atan2(H_cam, d);
                
                // Check if backdrop fits vertically in the vision cone
                const vertValid = (topBdAngle >= topVisionAngle) && (botBdAngle <= botVisionAngle);
                
                // Check if backdrop fits horizontally
                const horizValid = (W_bd <= 2 * d * Math.tan(beta / 2));
                
                if (vertValid && horizValid) {
                    bestD_m = d;
                    break; // Found the minimum valid distance!
                }
            }

            if (bestD_m === null) {
                // Cannot fit the backdrop at this angle (e.g., pointing away or too extreme)
                resTheoretical.innerText = "N/A";
                resPractical.innerText = "N/A";
                resAutoNote.innerText = "Góc chụp không bao quát được toàn bộ Backdrop!";
                drawCanvas(5, H_bd, H_cam, tiltRad, alpha, false);
                if(frontCtx) drawFrontCanvas(5, W_bd, H_bd, H_cam, tiltRad, alpha, beta, false);
                return;
            }

            const practicalDistance_m = bestD_m + 0.5;

            // Update UI
            resTheoretical.innerText = bestD_m.toFixed(2);
            resPractical.innerText = practicalDistance_m.toFixed(2);
            resAutoNote.innerText = "(Đã cộng thêm 0.5m dư dả)";

            // --- 3. Canvas Visualizer ---
            drawCanvas(bestD_m, H_bd, H_cam, tiltRad, alpha, true);
            if(frontCtx) drawFrontCanvas(bestD_m, W_bd, H_bd, H_cam, tiltRad, alpha, beta, true);
        } else {
            // MANUAL DISTANCE LOGIC
            let visW = 2 * manualD * Math.tan(beta / 2);
            resVisWidth.innerText = visW.toFixed(2);

            let topY = getRayYatX0(manualD, H_cam, topVisionAngle);
            let botY = getRayYatX0(manualD, H_cam, botVisionAngle);

            if (topY === 9999 || botY === 9999 || topY === -9999 || botY === -9999) {
                resVisHeight.innerText = "Vô cực";
                resVisNote.innerText = "Góc chụp hướng lên trời hoặc xuống đất";
            } else {
                let heightSpan = topY - botY;
                resVisHeight.innerText = heightSpan.toFixed(2);
                let note = `(Từ cao ${botY.toFixed(1)}m đến ${topY.toFixed(1)}m)`;
                if (topY >= H_bd && botY <= 0 && visW >= W_bd) {
                    note += " - ĐÃ BAO QUÁT BACKDROP";
                    resCardsManual.querySelector('.success').style.backgroundColor = "rgba(22, 163, 74, 0.05)";
                    resCardsManual.querySelector('.success').style.borderColor = "rgba(22, 163, 74, 0.2)";
                } else {
                    note += " - CHƯA BAO QUÁT HẾT BACKDROP";
                    resCardsManual.querySelector('.success').style.backgroundColor = "rgba(239, 68, 68, 0.05)";
                    resCardsManual.querySelector('.success').style.borderColor = "rgba(239, 68, 68, 0.3)";
                }
                resVisNote.innerText = note;
            }

            drawCanvas(manualD, H_bd, H_cam, tiltRad, alpha, true);
            if(frontCtx) drawFrontCanvas(manualD, W_bd, H_bd, H_cam, tiltRad, alpha, beta, true);
        }
    }

    function getRayYatX0(D, H, angle) {
        // Prevent infinity if angle is straight vertical
        if (Math.abs(Math.cos(angle)) < 0.001) return angle > 0 ? -9999 : 9999;
        return H - D * Math.tan(angle);
    }

    // Màu nhãn theo theme (sáng/tối) để chữ không bị chìm
    function getLabelColor() {
        return document.documentElement.getAttribute("data-theme") === "dark" ? "#e2e8f0" : "#1e293b";
    }

    // Vẽ silhouette 1 người để hình dung tỉ lệ (cx, groundY tính bằng px; hPx = chiều cao px)
    function drawPerson(c, cx, groundY, hPx) {
        const headR = hPx * 0.075;
        const headCy = groundY - hPx + headR;
        const neckY = headCy + headR;
        const shoulderHalf = hPx * 0.12;
        const footHalf = hPx * 0.05;
        c.save();
        c.fillStyle = "rgba(139, 92, 246, 0.5)";   // tím nhạt, nổi trên cả nền sáng/tối
        c.strokeStyle = "#8b5cf6";
        c.lineWidth = 1.5;
        // Thân (vai -> chân)
        c.beginPath();
        c.moveTo(cx - shoulderHalf, neckY + headR * 0.3);
        c.quadraticCurveTo(cx - shoulderHalf, groundY, cx - footHalf, groundY);
        c.lineTo(cx + footHalf, groundY);
        c.quadraticCurveTo(cx + shoulderHalf, groundY, cx + shoulderHalf, neckY + headR * 0.3);
        c.closePath();
        c.fill();
        c.stroke();
        // Đầu
        c.beginPath();
        c.arc(cx, headCy, headR, 0, 2 * Math.PI);
        c.fill();
        c.stroke();
        c.restore();
    }

    // Đường bo góc (an toàn cho mọi trình duyệt)
    function roundRectPath(c, x, y, w, h, r) {
        c.beginPath();
        c.moveTo(x + r, y);
        c.arcTo(x + w, y, x + w, y + h, r);
        c.arcTo(x + w, y + h, x, y + h, r);
        c.arcTo(x, y + h, x, y, r);
        c.arcTo(x, y, x + w, y, r);
        c.closePath();
    }

    // Vẽ icon máy ảnh nhìn nghiêng, ống kính chĩa sang trái (về phía backdrop).
    // (x, y) = vị trí mặt kính = đúng điểm camera (tia sáng phát ra từ đây).
    function drawSideCamera(c, x, y) {
        const fill = "#ef4444";
        const stroke = "#b91c1c";
        c.save();
        c.translate(x, y);
        c.lineWidth = 1.5;
        c.fillStyle = fill;
        c.strokeStyle = stroke;
        // Thân máy
        roundRectPath(c, 8, -9, 20, 18, 3); c.fill(); c.stroke();
        // Bướu ngắm/đèn trên nóc
        roundRectPath(c, 13, -13, 9, 4, 1.5); c.fill(); c.stroke();
        // Nút chụp
        c.fillStyle = "#fca5a5";
        roundRectPath(c, 23, -11, 3, 2, 1); c.fill();
        // Ống kính (hình thang thuôn từ thân ra mặt kính bên trái)
        c.fillStyle = fill;
        c.beginPath();
        c.moveTo(8, -6); c.lineTo(0, -7.5); c.lineTo(0, 7.5); c.lineTo(8, 6);
        c.closePath(); c.fill(); c.stroke();
        // Mặt kính
        c.beginPath();
        c.ellipse(0, 0, 2.6, 7, 0, 0, 2 * Math.PI);
        c.fillStyle = "#e0f2fe"; c.fill();
        c.strokeStyle = stroke; c.stroke();
        // Ánh sáng phản trên kính
        c.beginPath();
        c.ellipse(-0.5, -2.5, 1, 2.2, 0, 0, 2 * Math.PI);
        c.fillStyle = "rgba(255,255,255,0.75)"; c.fill();
        c.restore();
    }

    // Vẽ chân máy (tripod) đỡ camera: 3 chân xòe xuống mặt đất.
    // (ax, ay) = đỉnh chân máy (ngay dưới thân camera); groundY = mặt đất (px).
    function drawTripod(c, ax, ay, groundY) {
        const h = groundY - ay;
        if (h <= 6) return;
        const feet = [ax - h * 0.42, ax + h * 0.05, ax + h * 0.42];
        c.save();
        c.strokeStyle = "#64748b";
        c.fillStyle = "#475569";
        c.lineWidth = 3;
        c.lineCap = "round";
        // 3 chân
        c.beginPath();
        feet.forEach(fx => { c.moveTo(ax, ay); c.lineTo(fx, groundY); });
        c.stroke();
        // Thanh giằng ngang giữa chân
        c.lineWidth = 1.5;
        c.beginPath();
        c.moveTo(ax - h * 0.21, ay + h * 0.5);
        c.lineTo(ax + h * 0.21, ay + h * 0.5);
        c.stroke();
        // Bàn chân
        feet.forEach(fx => { c.beginPath(); c.arc(fx, groundY, 2.5, 0, 2 * Math.PI); c.fill(); });
        c.restore();
    }

    function drawCanvas(distance_m, bdHeight_m, camHeight_m, tiltRad, alpha, isValid) {
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        const labelColor = getLabelColor();

        const width = canvas.width;
        const height = canvas.height;
        
        const marginX = 80;
        const marginY = 60;
        const drawWidth = width - marginX * 2;
        const drawHeight = height - marginY * 2;

        const maxX_m = distance_m + 1;
        
        // Calculate Y intersections at X=0 to determine needed canvas height
        const topVisionY_at_0 = getRayYatX0(distance_m, camHeight_m, tiltRad - alpha/2);
        const botVisionY_at_0 = getRayYatX0(distance_m, camHeight_m, tiltRad + alpha/2);
        
        // Bound the Y range so the scale doesn't blow up if rays shoot infinitely far up/down
        const boundedTopY = Math.max(bdHeight_m, Math.min(topVisionY_at_0, bdHeight_m + 5));
        const boundedBotY = Math.min(0, Math.max(botVisionY_at_0, -5));

        const maxY_m = Math.max(bdHeight_m, boundedTopY, camHeight_m) + 0.5;
        const minY_m = Math.min(0, boundedBotY) - 0.5;

        const totalY_m = maxY_m - minY_m;

        const scaleX = drawWidth / maxX_m;
        const scaleY = drawHeight / totalY_m;
        const scale = Math.min(scaleX, scaleY);
        
        const originY_px = height - marginY + minY_m * scale;
        
        const toX = (m) => marginX + m * scale;
        const toY = (m) => originY_px - m * scale;

        // Draw Ground
        ctx.beginPath();
        ctx.moveTo(marginX / 2, toY(0));
        ctx.lineTo(width - marginX / 2, toY(0));
        ctx.strokeStyle = "#94a3b8"; 
        ctx.lineWidth = 2;
        ctx.stroke();

        // Draw Backdrop
        const bdStartX = toX(0);
        const bdStartY = toY(0);
        const bdTopY = toY(bdHeight_m);
        
        ctx.beginPath();
        ctx.rect(bdStartX - 5, bdTopY, 10, bdStartY - bdTopY);
        ctx.fillStyle = "#3b82f6";
        ctx.fill();
        ctx.strokeStyle = "#1d4ed8";
        ctx.stroke();

        ctx.fillStyle = labelColor;
        ctx.font = "bold 12px sans-serif";
        ctx.textAlign = "right";
        ctx.fillText(`Backdrop`, bdStartX - 10, bdTopY + 10);
        ctx.fillText(`(${bdHeight_m.toFixed(1)}m)`, bdStartX - 10, bdTopY + 25);

        // Draw Camera
        const camX = toX(distance_m);
        const camY = toY(camHeight_m);

        drawTripod(ctx, camX + 18, camY + 9, toY(0));
        drawSideCamera(ctx, camX, camY);

        ctx.fillStyle = labelColor;
        ctx.textAlign = "left";
        ctx.font = "bold 12px sans-serif";
        ctx.fillText(`Camera`, camX + 32, camY - 6);
        ctx.fillText(`(H: ${camHeight_m.toFixed(1)}m)`, camX + 32, camY + 9);

        if (isValid) {
            // Draw Optical Axis
            ctx.beginPath();
            ctx.setLineDash([2, 4]);
            ctx.moveTo(camX, camY);
            ctx.lineTo(toX(0), toY(getRayYatX0(distance_m, camHeight_m, tiltRad)));
            ctx.strokeStyle = "#94a3b8";
            ctx.lineWidth = 1;
            ctx.stroke();
            ctx.setLineDash([]);

            // Draw Vision Cone (Top and Bottom rays)
            ctx.beginPath();
            ctx.moveTo(camX, camY);
            ctx.lineTo(toX(0), toY(topVisionY_at_0));
            ctx.moveTo(camX, camY);
            ctx.lineTo(toX(0), toY(botVisionY_at_0));
            ctx.strokeStyle = "rgba(245, 158, 11, 0.5)";
            ctx.lineWidth = 2;
            ctx.stroke();

            // Fill Vision Cone lightly
            ctx.beginPath();
            ctx.moveTo(camX, camY);
            ctx.lineTo(toX(0), toY(topVisionY_at_0));
            ctx.lineTo(toX(0), toY(botVisionY_at_0));
            ctx.closePath();
            ctx.fillStyle = "rgba(245, 158, 11, 0.1)";
            ctx.fill();

            // Draw Measurement Line
            const groundYOffset = -0.3;
            ctx.beginPath();
            ctx.moveTo(toX(0), toY(groundYOffset));
            ctx.lineTo(toX(distance_m), toY(groundYOffset));
            ctx.strokeStyle = "#10b981"; 
            ctx.lineWidth = 2;
            ctx.stroke();
            
            ctx.beginPath();
            ctx.moveTo(toX(0), toY(groundYOffset + 0.1));
            ctx.lineTo(toX(0), toY(groundYOffset - 0.1));
            ctx.moveTo(toX(distance_m), toY(groundYOffset + 0.1));
            ctx.lineTo(toX(distance_m), toY(groundYOffset - 0.1));
            ctx.stroke();

            ctx.fillStyle = "#10b981";
            ctx.textAlign = "center";
            ctx.font = "bold 14px sans-serif";
            ctx.fillText(`${distance_m.toFixed(2)}m`, toX(distance_m / 2), toY(groundYOffset - 0.15));

            // --- Demo: 2 người cao 1.65m đứng gần backdrop để hình dung tỉ lệ ---
            const PERSON_H = 1.65;
            const personHpx = PERSON_H * scale;
            const p1x = Math.min(0.6, distance_m * 0.25);  // người trước
            const p2x = Math.min(1.0, distance_m * 0.42);  // người sau
            drawPerson(ctx, toX(p2x), toY(0), personHpx);
            drawPerson(ctx, toX(p1x), toY(0), personHpx);
            ctx.fillStyle = labelColor;
            ctx.textAlign = "left";
            ctx.font = "bold 11px sans-serif";
            ctx.fillText("Người 1.65m", toX(p1x) + personHpx * 0.14, toY(PERSON_H) - 4);
        } else {
            ctx.fillStyle = "#ef4444";
            ctx.textAlign = "center";
            ctx.font = "bold 16px sans-serif";
            ctx.fillText("Góc chụp này không thể bao quát toàn bộ backdrop!", width/2, height/2);
        }
    }

    function drawFrontCanvas(distance_m, bdWidth_m, bdHeight_m, camHeight_m, tiltRad, alpha, beta, isValid) {
        frontCtx.clearRect(0, 0, frontCanvas.width, frontCanvas.height);

        const width = frontCanvas.width;
        const height = frontCanvas.height;
        
        const marginX = 40;
        const marginY = 40;
        const drawWidth = width - marginX * 2;
        const drawHeight = height - marginY * 2;

        const X = Math.tan(beta / 2);
        const Y = Math.tan(alpha / 2);
        
        const corners = [
            { x: -X, y: Y },  // Top-Left
            { x: X, y: Y },   // Top-Right
            { x: X, y: -Y },  // Bottom-Right
            { x: -X, y: -Y }  // Bottom-Left
        ];
        
        let minX = -bdWidth_m / 2;
        let maxX = bdWidth_m / 2;
        let minY = 0;
        let maxY = bdHeight_m;

        const hitPoints = corners.map(c => {
            const dirY = c.y * Math.cos(tiltRad) - Math.sin(tiltRad);
            const dirZ = c.y * Math.sin(tiltRad) + Math.cos(tiltRad);
            let safeZ = dirZ;
            if (safeZ < 0.001) safeZ = 0.001; // Avoid divide by zero if looking up/down parallel to backdrop
            
            const hitX = distance_m * c.x / safeZ;
            const hitY = camHeight_m + distance_m * dirY / safeZ;
            return { x: hitX, y: hitY };
        });

        if (isValid) {
            hitPoints.forEach(p => {
                if (Math.abs(p.x) < 100 && Math.abs(p.y) < 100) {
                    minX = Math.min(minX, p.x);
                    maxX = Math.max(maxX, p.x);
                    minY = Math.min(minY, p.y);
                    maxY = Math.max(maxY, p.y);
                }
            });
        }
        
        const padX = (maxX - minX) * 0.1;
        const padY = (maxY - minY) * 0.1;
        minX -= Math.max(0.5, padX); maxX += Math.max(0.5, padX);
        minY -= Math.max(0.5, padY); maxY += Math.max(0.5, padY);
        
        if (minY > -0.5) minY = -0.5; // Always show ground

        const totalX_m = maxX - minX;
        const totalY_m = maxY - minY;

        const scaleX = drawWidth / totalX_m;
        const scaleY = drawHeight / totalY_m;
        const scale = Math.min(scaleX, scaleY);
        
        const originX_px = width / 2 - ((maxX + minX) / 2) * scale;
        const originY_px = height - marginY + minY * scale;
        
        const toX = (m) => originX_px + m * scale;
        const toY = (m) => originY_px - m * scale;

        // Draw Ground Line
        frontCtx.beginPath();
        frontCtx.moveTo(0, toY(0));
        frontCtx.lineTo(width, toY(0));
        frontCtx.strokeStyle = "#94a3b8";
        frontCtx.lineWidth = 2;
        frontCtx.stroke();

        // Draw Backdrop
        const bdLeft = toX(-bdWidth_m / 2);
        const bdRight = toX(bdWidth_m / 2);
        const bdTop = toY(bdHeight_m);
        const bdBot = toY(0);

        frontCtx.beginPath();
        frontCtx.rect(bdLeft, bdTop, bdRight - bdLeft, bdBot - bdTop);
        frontCtx.fillStyle = "#3b82f6";
        frontCtx.fill();
        frontCtx.strokeStyle = "#1d4ed8";
        frontCtx.lineWidth = 2;
        frontCtx.stroke();
        
        frontCtx.fillStyle = "#fff";
        frontCtx.textAlign = "center";
        frontCtx.font = "bold 14px sans-serif";
        frontCtx.fillText(`Backdrop`, toX(0), bdTop + (bdBot - bdTop)/2);
        frontCtx.font = "12px sans-serif";
        frontCtx.fillText(`${bdWidth_m.toFixed(1)}m x ${bdHeight_m.toFixed(1)}m`, toX(0), bdTop + (bdBot - bdTop)/2 + 20);

        if (isValid) {
            // Draw Camera Footprint (Trapezoid/Rectangle)
            frontCtx.beginPath();
            frontCtx.moveTo(toX(hitPoints[0].x), toY(hitPoints[0].y));
            frontCtx.lineTo(toX(hitPoints[1].x), toY(hitPoints[1].y));
            frontCtx.lineTo(toX(hitPoints[2].x), toY(hitPoints[2].y));
            frontCtx.lineTo(toX(hitPoints[3].x), toY(hitPoints[3].y));
            frontCtx.closePath();
            
            frontCtx.fillStyle = "rgba(245, 158, 11, 0.3)";
            frontCtx.fill();
            frontCtx.strokeStyle = "#d97706";
            frontCtx.lineWidth = 2;
            frontCtx.stroke();
            
            // Draw camera center crosshair
            const cX = toX(0);
            const cY = toY(camHeight_m - distance_m * Math.tan(tiltRad));
            frontCtx.beginPath();
            frontCtx.moveTo(cX - 8, cY); frontCtx.lineTo(cX + 8, cY);
            frontCtx.moveTo(cX, cY - 8); frontCtx.lineTo(cX, cY + 8);
            frontCtx.strokeStyle = "#ef4444";
            frontCtx.lineWidth = 2;
            frontCtx.stroke();

            // Highlight intersection boundaries if it overflows
            frontCtx.fillStyle = "#d97706";
            frontCtx.textAlign = "center";
            frontCtx.font = "bold 12px sans-serif";
            
            // Text is placed near the top ray center
            frontCtx.fillText("Vùng Camera", toX(0), toY(hitPoints[0].y) - 20);
            frontCtx.fillText("Nhìn Thấy", toX(0), toY(hitPoints[0].y) - 8);

            // --- Demo: 2 người cao 1.65m đứng cạnh nhau trước backdrop ---
            const PERSON_H = 1.65;
            const personHpx = PERSON_H * scale;
            drawPerson(frontCtx, toX(-0.4), toY(0), personHpx);
            drawPerson(frontCtx, toX(0.4), toY(0), personHpx);
        } else {
            frontCtx.fillStyle = "#ef4444";
            frontCtx.textAlign = "center";
            frontCtx.font = "bold 16px sans-serif";
            frontCtx.fillText("Góc chụp này không thể bao quát toàn bộ backdrop!", width/2, height/2);
        }
    }
});

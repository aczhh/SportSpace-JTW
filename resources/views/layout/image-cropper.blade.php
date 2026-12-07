@once
<script>
(function () {
  const MIN_SIZE = 32;
  const HANDLE_HIT = 16;

  window.initInlineCropper = function (inputEl, canvasEl, labelEl, hintEl, options = {}) {
    if (!inputEl || !canvasEl || !inputEl.files || !inputEl.files[0]) return;
    if (inputEl.dataset.croppingSelf === '1') return;

    const file = inputEl.files[0];
    if (labelEl) labelEl.textContent = file.name;

    const lockSquare = Boolean(options.lockSquare);
    const img = new Image();
    const objectUrl = URL.createObjectURL(file);

    const state = {
      img,
      natW: 0,
      natH: 0,
      dispW: 0,
      dispH: 0,
      crop: { x: 0, y: 0, w: 0, h: 0 },
      dragMode: null,
      dragStart: null,
      fileName: file.name,
      fileType: file.type || 'image/jpeg',
    };

    function clamp(val, min, max) {
      return Math.max(min, Math.min(max, val));
    }

    function applyCropToInput() {
      if (!state.natW || !state.dispW) return;
      const scaleX = state.natW / state.dispW;
      const scaleY = state.natH / state.dispH;

      const sx = Math.round(state.crop.x * scaleX);
      const sy = Math.round(state.crop.y * scaleY);
      const sw = Math.max(1, Math.round(state.crop.w * scaleX));
      const sh = Math.max(1, Math.round(state.crop.h * scaleY));

      const maxOut = 1400;
      const outScale = Math.min(1, maxOut / Math.max(sw, sh));
      const outW = Math.max(1, Math.round(sw * outScale));
      const outH = Math.max(1, Math.round(sh * outScale));

      const off = document.createElement('canvas');
      off.width = outW;
      off.height = outH;
      off.getContext('2d').drawImage(state.img, sx, sy, sw, sh, 0, 0, outW, outH);

      const mime = ['image/png', 'image/webp', 'image/jpeg'].includes(state.fileType)
        ? state.fileType
        : 'image/jpeg';

      const saveBlob = (blob, finalMime) => {
        if (!blob) return;
        const extMap = { 'image/png': 'png', 'image/webp': 'webp', 'image/jpeg': 'jpg' };
        const ext = extMap[finalMime] || 'jpg';
        const base = state.fileName.replace(/\.[^.]+$/, '');
        const croppedFile = new File([blob], base + '.' + ext, { type: finalMime });

        const dt = new DataTransfer();
        dt.items.add(croppedFile);
        inputEl.dataset.croppingSelf = '1';
        inputEl.files = dt.files;
        setTimeout(() => { delete inputEl.dataset.croppingSelf; }, 0);
      };

      off.toBlob((blob) => {
        if (blob && blob.size > 2 * 1024 * 1024) {
          off.toBlob((smaller) => {
            saveBlob(smaller || blob, smaller ? 'image/jpeg' : mime);
          }, 'image/jpeg', 0.85);
          return;
        }
        saveBlob(blob, mime);
      }, mime, 0.9);
    }

    function draw() {
      const ctx = canvasEl.getContext('2d');
      const { dispW, dispH, crop } = state;

      ctx.clearRect(0, 0, dispW, dispH);
      ctx.drawImage(state.img, 0, 0, dispW, dispH);

      // Gelapkan area yang akan terpotong
      ctx.fillStyle = 'rgba(0, 0, 0, 0.55)';
      ctx.beginPath();
      ctx.rect(0, 0, dispW, dispH);
      ctx.rect(crop.x, crop.y, crop.w, crop.h);
      ctx.fill('evenodd');

      // Garis bantu 3x3
      ctx.strokeStyle = 'rgba(255, 255, 255, 0.35)';
      ctx.lineWidth = 1;
      ctx.beginPath();
      ctx.moveTo(crop.x + crop.w / 3, crop.y);
      ctx.lineTo(crop.x + crop.w / 3, crop.y + crop.h);
      ctx.moveTo(crop.x + (crop.w * 2) / 3, crop.y);
      ctx.lineTo(crop.x + (crop.w * 2) / 3, crop.y + crop.h);
      ctx.moveTo(crop.x, crop.y + crop.h / 3);
      ctx.lineTo(crop.x + crop.w, crop.y + crop.h / 3);
      ctx.moveTo(crop.x, crop.y + (crop.h * 2) / 3);
      ctx.lineTo(crop.x + crop.w, crop.y + (crop.h * 2) / 3);
      ctx.stroke();

      // Garis kotak potong
      ctx.strokeStyle = '#BFFF1A';
      ctx.lineWidth = 2.5;
      ctx.strokeRect(crop.x, crop.y, crop.w, crop.h);

      // Titik tarik di 4 sudut + 4 sisi
      const handles = [
        [crop.x, crop.y],
        [crop.x + crop.w, crop.y],
        [crop.x, crop.y + crop.h],
        [crop.x + crop.w, crop.y + crop.h],
      ];
      if (!lockSquare) {
        handles.push(
          [crop.x + crop.w / 2, crop.y],
          [crop.x + crop.w / 2, crop.y + crop.h],
          [crop.x, crop.y + crop.h / 2],
          [crop.x + crop.w, crop.y + crop.h / 2]
        );
      }

      ctx.fillStyle = '#BFFF1A';
      ctx.strokeStyle = '#121418';
      ctx.lineWidth = 2;
      handles.forEach(([hx, hy]) => {
        ctx.beginPath();
        ctx.arc(hx, hy, 6, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
      });
    }

    function getPos(e) {
      const rect = canvasEl.getBoundingClientRect();
      return {
        x: (e.clientX - rect.left) * (canvasEl.width / rect.width),
        y: (e.clientY - rect.top) * (canvasEl.height / rect.height),
      };
    }

    function detectHit(px, py) {
      const { x, y, w, h } = state.crop;
      const points = [
        ['tl', x, y],
        ['tr', x + w, y],
        ['bl', x, y + h],
        ['br', x + w, y + h],
      ];
      if (!lockSquare) {
        points.push(
          ['t', x + w / 2, y],
          ['b', x + w / 2, y + h],
          ['l', x, y + h / 2],
          ['r', x + w, y + h / 2]
        );
      }
      for (const [mode, hx, hy] of points) {
        if (Math.hypot(px - hx, py - hy) <= HANDLE_HIT) return mode;
      }
      if (px >= x && px <= x + w && py >= y && py <= y + h) return 'move';
      return null;
    }

    canvasEl._cropState = state;

    if (!canvasEl.dataset.inlineCropBound) {
      canvasEl.dataset.inlineCropBound = '1';

      canvasEl.addEventListener('pointerdown', (e) => {
        const s = canvasEl._cropState;
        if (!s) return;
        const pos = getPos(e);
        s.dragMode = detectHit(pos.x, pos.y);
        if (!s.dragMode) {
          s.crop.x = clamp(pos.x - s.crop.w / 2, 0, s.dispW - s.crop.w);
          s.crop.y = clamp(pos.y - s.crop.h / 2, 0, s.dispH - s.crop.h);
          draw();
          s.dragMode = 'move';
        }
        s.dragStart = { px: pos.x, py: pos.y, crop: { ...s.crop } };
        canvasEl.setPointerCapture(e.pointerId);
      });

      canvasEl.addEventListener('pointermove', (e) => {
        const s = canvasEl._cropState;
        if (!s) return;
        const pos = getPos(e);

        if (!s.dragMode || !s.dragStart) {
          const hit = detectHit(pos.x, pos.y);
          const cursors = {
            tl: 'nwse-resize', br: 'nwse-resize',
            tr: 'nesw-resize', bl: 'nesw-resize',
            t: 'ns-resize', b: 'ns-resize',
            l: 'ew-resize', r: 'ew-resize',
            move: 'move',
          };
          canvasEl.style.cursor = cursors[hit] || 'crosshair';
          return;
        }

        const dx = pos.x - s.dragStart.px;
        const dy = pos.y - s.dragStart.py;
        const orig = s.dragStart.crop;
        const { dispW, dispH } = s;

        if (s.dragMode === 'move') {
          s.crop.x = clamp(orig.x + dx, 0, dispW - orig.w);
          s.crop.y = clamp(orig.y + dy, 0, dispH - orig.h);
          draw();
          return;
        }

        let left = orig.x;
        let top = orig.y;
        let right = orig.x + orig.w;
        let bottom = orig.y + orig.h;

        if (lockSquare) {
          if (s.dragMode === 'br') {
            const size = clamp(Math.max(orig.w + dx, orig.h + dy), MIN_SIZE, Math.min(dispW - left, dispH - top));
            right = left + size;
            bottom = top + size;
          } else if (s.dragMode === 'tr') {
            const size = clamp(Math.max(orig.w + dx, orig.h - dy), MIN_SIZE, Math.min(dispW - left, bottom));
            right = left + size;
            top = bottom - size;
          } else if (s.dragMode === 'bl') {
            const size = clamp(Math.max(orig.w - dx, orig.h + dy), MIN_SIZE, Math.min(right, dispH - top));
            left = right - size;
            bottom = top + size;
          } else if (s.dragMode === 'tl') {
            const size = clamp(Math.max(orig.w - dx, orig.h - dy), MIN_SIZE, Math.min(right, bottom));
            left = right - size;
            top = bottom - size;
          }
        } else {
          if (s.dragMode.includes('l')) left = clamp(orig.x + dx, 0, right - MIN_SIZE);
          if (s.dragMode.includes('r')) right = clamp(orig.x + orig.w + dx, left + MIN_SIZE, dispW);
          if (s.dragMode.includes('t')) top = clamp(orig.y + dy, 0, bottom - MIN_SIZE);
          if (s.dragMode.includes('b')) bottom = clamp(orig.y + orig.h + dy, top + MIN_SIZE, dispH);
        }

        s.crop = { x: left, y: top, w: right - left, h: bottom - top };
        draw();
      });

      const finishDrag = () => {
        const s = canvasEl._cropState;
        if (!s || !s.dragMode) return;
        s.dragMode = null;
        s.dragStart = null;
        applyCropToInput();
      };
      canvasEl.addEventListener('pointerup', finishDrag);
      canvasEl.addEventListener('pointercancel', finishDrag);
    }

    img.onload = function () {
      URL.revokeObjectURL(objectUrl);

      const parentW = canvasEl.parentElement?.clientWidth || 320;
      const maxW = Math.max(220, Math.min(480, parentW));
      const maxH = 260;
      const scale = Math.min(maxW / img.naturalWidth, maxH / img.naturalHeight, 1);

      state.natW = img.naturalWidth;
      state.natH = img.naturalHeight;
      state.dispW = Math.max(120, Math.round(img.naturalWidth * scale));
      state.dispH = Math.max(120, Math.round(img.naturalHeight * scale));

      canvasEl.width = state.dispW;
      canvasEl.height = state.dispH;
      canvasEl.style.display = 'block';
      if (hintEl) hintEl.style.display = 'block';

      if (lockSquare) {
        const size = Math.min(state.dispW, state.dispH) * 0.85;
        state.crop = {
          x: (state.dispW - size) / 2,
          y: (state.dispH - size) / 2,
          w: size,
          h: size,
        };
      } else {
        const cw = state.dispW * 0.85;
        const ch = state.dispH * 0.85;
        state.crop = {
          x: (state.dispW - cw) / 2,
          y: (state.dispH - ch) / 2,
          w: cw,
          h: ch,
        };
      }

      draw();
      applyCropToInput();
    };

    img.src = objectUrl;
  };
})();
</script>
@endonce

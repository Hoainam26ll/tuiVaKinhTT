/* AutoReload.js — dùng cho tất cả các trang
 * - Poll HEAD để phát hiện thay đổi (ETag/Last-Modified)
 * - Tự reload theo chu kỳ khi không có ETag
 * - Dừng khi tab ẩn (mặc định) & backoff khi lỗi mạng
 * - API: window.AutoReload.pause(), resume(), reloadAll()
 *
 * Cấu hình (qua data-attributes ở thẻ <script src=".../autoreload.js">):
 *   data-interval-ms="300000"      // chu kỳ poll (ms), mặc định 300000 = 5 phút
 *   data-pause-when-hidden="1"     // 1|0 tạm dừng khi tab ẩn, mặc định 1
 *   data-hard-reload="0"           // 1|0 dùng location.reload(true) (cache-bust), mặc định 0
 *   data-min-interval-ms="15000"   // tối thiểu 15s
 *   data-max-backoff-ms="300000"   // backoff tối đa 5 phút
 */

(function () {
  const scriptEl = document.currentScript || (function () {
    const scripts = document.getElementsByTagName('script');
    return scripts[scripts.length - 1];
  })();

  // === Cấu hình ===
  const cfg = {
    intervalMs: toInt(getAttr('data-interval-ms'), 300000, 15000),
    pauseWhenHidden: toBool(getAttr('data-pause-when-hidden'), true),
    hardReload: toBool(getAttr('data-hard-reload'), false),
    minIntervalMs: toInt(getAttr('data-min-interval-ms'), 15000, 5000),
    maxBackoffMs: toInt(getAttr('data-max-backoff-ms'), 300000, 60000),
  };

  let timerId = null;
  let paused = false;
  let backoffMs = cfg.intervalMs;
  let firstRun = true;

  // Lưu fingerprint hiện tại của trang để so sánh
  let currentSig = { etag: null, last: null, url: normUrl(location.href) };

  // BroadcastChannel: reload đồng bộ các tab
  let bc;
  try { bc = new BroadcastChannel('dreambag:autoreload'); } catch (_) {}

  if (bc) {
    bc.onmessage = (e) => {
      if (e && e.data === 'reload-now') doReload();
      if (e && e.data === 'pause') pause();
      if (e && e.data === 'resume') resume();
    };
  }

  // Public API
  window.AutoReload = {
    pause, resume, reloadAll,
    config: Object.freeze(cfg)
  };

  // Khởi động
  startLoop();

  // Dừng/tiếp tục khi tab ẩn/hiện
  if (cfg.pauseWhenHidden) {
    document.addEventListener('visibilitychange', () => {
      if (document.hidden) pause(true);
      else resume(true);
    });
  }

  // ========== Functions ==========

  function startLoop() {
    clearLoop();
    scheduleNext(0);
  }

  function clearLoop() {
    if (timerId) { clearTimeout(timerId); timerId = null; }
  }

  function scheduleNext(delay) {
    clearLoop();
    timerId = setTimeout(step, Math.max(delay, 0));
  }

  async function step() {
    if (paused) return; // đang tạm dừng

    try {
      const url = currentSig.url;
      const headers = {};
      if (currentSig.etag) headers['If-None-Match'] = currentSig.etag;
      if (currentSig.last) headers['If-Modified-Since'] = currentSig.last;

      // HEAD để nhanh & không lấy body
      const res = await fetch(url, {
        method: 'HEAD',
        cache: 'no-store',
        credentials: 'same-origin',
        headers
      });

      // Nếu server có header yêu cầu reload ngay
      const xReload = res.headers.get('X-Reload-Now');
      if (xReload && xReload.toString().toLowerCase() === 'yes') {
        return doReload();
      }

      // 304 => không đổi
      if (res.status === 304) {
        backoffMs = cfg.intervalMs;
        return scheduleNext(cfg.intervalMs);
      }

      // 200 => đọc ETag/Last-Modified
      if (res.ok) {
        const etag = res.headers.get('ETag');
        const last = res.headers.get('Last-Modified');

        // lần chạy đầu chỉ ghi nhận, chưa reload
        if (firstRun) {
          currentSig.etag = etag;
          currentSig.last = last;
          firstRun = false;
          backoffMs = cfg.intervalMs;
          return scheduleNext(cfg.intervalMs);
        }

        // nếu server không hỗ trợ ETag/Last-Modified, fallback sang tick reload định kỳ
        if (!etag && !last) {
          backoffMs = cfg.intervalMs;
          return scheduleNext(cfg.intervalMs);
        }

        // so khác fingerprint ⇒ reload
        if ((etag && etag !== currentSig.etag) || (last && last !== currentSig.last)) {
          return doReload();
        }

        // không đổi
        backoffMs = cfg.intervalMs;
        return scheduleNext(cfg.intervalMs);
      }

      // Bị 401/403 ⇒ có thể hết phiên => reload để chuyển login
      if (res.status === 401 || res.status === 403) {
        return doReload();
      }

      // Lỗi khác ⇒ backoff
      backoffMs = Math.min(nextBackoff(backoffMs), cfg.maxBackoffMs);
      scheduleNext(backoffMs);
    } catch (err) {
      // Lỗi mạng ⇒ backoff
      backoffMs = Math.min(nextBackoff(backoffMs), cfg.maxBackoffMs);
      scheduleNext(backoffMs);
    }
  }

  function doReload() {
    // Đồng bộ với các tab khác
    if (bc) try { bc.postMessage('reload-now'); } catch (_) {}

    if (cfg.hardReload) {
      // hard: xóa cache
      location.reload(true);
    } else {
      // soft: vẫn bỏ cache nhờ no-store ở bước poll, nhưng để trình duyệt tự quyết
      location.reload();
    }
  }

  function pause(fromVisibility) {
    if (paused) return;
    paused = true;
    clearLoop();
    if (!fromVisibility && bc) try { bc.postMessage('pause'); } catch (_) {}
  }

  function resume(fromVisibility) {
    if (!paused) return;
    paused = false;
    if (!fromVisibility && bc) try { bc.postMessage('resume'); } catch (_) {}
    scheduleNext(cfg.minIntervalMs);
  }

  function reloadAll() {
    if (bc) try { bc.postMessage('reload-now'); } catch (_) {}
    doReload();
  }

  function nextBackoff(ms) {
    const base = Math.max(ms, cfg.minIntervalMs);
    return base * 2;
  }

  function getAttr(name) {
    return scriptEl ? scriptEl.getAttribute(name) : null;
  }

  function toInt(v, def, min) {
    const n = parseInt(v, 10);
    if (Number.isFinite(n) && n > 0) return Math.max(n, min || 0);
    return def;
  }

  function toBool(v, def) {
    if (v == null) return !!def;
    const s = String(v).trim();
    if (s === '1' || /^true$/i.test(s)) return true;
    if (s === '0' || /^false$/i.test(s)) return false;
    return !!def;
  }

  function normUrl(href) {
    // bỏ hash để tránh 2 URL khác fingerprint vì #state
    try {
      const u = new URL(href, location.origin);
      u.hash = '';
      return u.toString();
    } catch { return href.split('#')[0]; }
  }
})();

/* 3D-просмотр упаковки: бутылка, пакет молока, коробка.
   Three.js подгружается только при первом открытии работы с моделью. */
(() => {
  'use strict';

  const CDN = 'https://cdnjs.cloudflare.com/ajax/libs/three.js/r128/three.min.js';
  const reduceMotion = typeof matchMedia === 'function' && matchMedia('(prefers-reduced-motion: reduce)').matches;
  let loader = null;

  function loadScript(src) {
    return new Promise((ok, fail) => {
      const s = document.createElement('script');
      s.src = src;
      s.onload = ok;
      s.onerror = () => fail(new Error('load ' + src));
      document.head.append(s);
    });
  }

  // Сначала локальный файл (assets/js/vendor/three.min.js), если его нет, то CDN
  function loadThree() {
    if (window.THREE) return Promise.resolve();
    if (!loader) {
      const local = window.SP_THREE_LOCAL;
      loader = (local ? loadScript(local).catch(() => loadScript(CDN)) : loadScript(CDN))
        .then(() => { if (!window.THREE) throw new Error('THREE missing'); })
        .catch((e) => { loader = null; throw e; });
    }
    return loader;
  }

  const lin = (hex) => new THREE.Color(hex).convertSRGBToLinear();

  /* ---------- Текстуры ---------- */

  // Если развёртка не загружена, рисуем пробную этикетку
  function demoTexture(type, hex) {
    const bottle = type === 'bottle';
    const W = bottle ? 1500 : 800;
    const H = bottle ? 400 : (type === 'pouch' ? 1100 : 1000);
    const c = document.createElement('canvas');
    c.width = W; c.height = H;
    const g = c.getContext('2d');
    g.fillStyle = '#FFFFFF';
    g.fillRect(0, 0, W, H);

    const base = H * 0.64;
    g.beginPath();
    g.moveTo(0, base);
    for (let x = 0; x <= W; x += 8) g.lineTo(x, base + Math.sin(x / W * Math.PI * 4) * H * 0.035);
    g.lineTo(W, H); g.lineTo(0, H); g.closePath();
    g.fillStyle = hex;
    g.fill();

    g.fillStyle = '#0A0A0B';
    g.textAlign = 'center';
    g.textBaseline = 'middle';
    g.font = '800 ' + Math.round(H * (bottle ? 0.26 : 0.11)) + 'px "Inter Tight", Arial, sans-serif';
    g.fillText('SifatPrint', W / 2, H * (bottle ? 0.34 : 0.3));

    const t = new THREE.CanvasTexture(c);
    t.encoding = THREE.sRGBEncoding;
    return t;
  }

  function getTexture(spec) {
    return new Promise((ok) => {
      const fallback = () => ok(demoTexture(spec.type, spec.color || '#E5007D'));
      if (!spec.texture) return fallback();
      new THREE.TextureLoader().load(
        spec.texture,
        (t) => { t.encoding = THREE.sRGBEncoding; ok(t); },
        undefined,
        fallback
      );
    });
  }

  /* ---------- Модели ---------- */

  // Бутылка: тело вращения по профилю, этикетка-цилиндр, крышка
  function buildBottle(tex, color) {
    const g = new THREE.Group();
    const profile = [[0, -1], [.44, -1], [.545, -.93], [.56, -.78], [.56, .18], [.5, .44], [.3, .64], [.22, .76], [.22, .98], [0, .98]]
      .map(([x, y]) => new THREE.Vector2(x, y));
    const body = new THREE.Mesh(
      new THREE.LatheGeometry(profile, 64),
      new THREE.MeshStandardMaterial({ color: lin('#F2F5F8'), roughness: .25, metalness: 0, side: THREE.DoubleSide })
    );
    const label = new THREE.Mesh(
      new THREE.CylinderGeometry(.565, .565, .95, 64, 1, true),
      new THREE.MeshStandardMaterial({ map: tex, roughness: .55, metalness: 0 })
    );
    label.position.y = -.35;
    label.rotation.y = Math.PI;
    const cap = new THREE.Mesh(
      new THREE.CylinderGeometry(.25, .25, .3, 40),
      new THREE.MeshStandardMaterial({ color: lin(color), roughness: .4 })
    );
    cap.position.y = 1.12;
    g.add(body, label, cap);
    return g;
  }

  // Пакет молока: две выпуклые стороны, сшитые по краям, и швы сверху и снизу
  function buildPouch(tex, color) {
    const g = new THREE.Group();
    const w = 1.5, h = 2.1, d = .4, S = 48;
    const side = (flip) => {
      const geo = new THREE.PlaneGeometry(w, h, S, S);
      const p = geo.attributes.position;
      for (let i = 0; i < p.count; i++) {
        const x = p.getX(i) / (w / 2);
        const y = p.getY(i) / (h / 2);
        const bx = Math.pow(Math.max(0, 1 - x * x), .55);
        const by = Math.pow(Math.max(0, 1 - Math.pow(Math.abs(y), 2.4)), .5);
        p.setZ(i, d * bx * by);
      }
      geo.computeVertexNormals();
      const m = new THREE.Mesh(geo, new THREE.MeshStandardMaterial({ map: tex, roughness: .35, metalness: .05 }));
      if (flip) m.rotation.y = Math.PI;
      return m;
    };
    g.add(side(false), side(true));
    const seal = new THREE.MeshStandardMaterial({ color: lin(color), roughness: .6 });
    [h / 2, -h / 2].forEach((y) => {
      const s = new THREE.Mesh(new THREE.BoxGeometry(w * 1.02, .12, .05), seal);
      s.position.y = y;
      g.add(s);
    });
    return g;
  }

  // Коробка: дизайн на лицевой и задней сторонах
  function buildBox(tex, color) {
    const g = new THREE.Group();
    const side = new THREE.MeshStandardMaterial({ color: lin(color), roughness: .6 });
    const face = new THREE.MeshStandardMaterial({ map: tex, roughness: .5 });
    g.add(new THREE.Mesh(new THREE.BoxGeometry(1.35, 1.9, .85), [side, side, side, side, face, face]));
    return g;
  }

  function buildModel(spec, tex) {
    const color = spec.color || '#E5007D';
    if (spec.type === 'bottle') return buildBottle(tex, color);
    if (spec.type === 'pouch') return buildPouch(tex, color);
    return buildBox(tex, color);
  }

  /* ---------- Сцена ---------- */

  async function start(wrap, spec, msg) {
    const tex = await getTexture(spec);

    let renderer;
    try {
      renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true });
    } catch (e) {
      msg.textContent = '3D недоступно в этом браузере.';
      return null;
    }
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    renderer.outputEncoding = THREE.sRGBEncoding;
    renderer.setClearColor(0x000000, 0);
    const canvas = renderer.domElement;
    wrap.append(canvas);
    tex.anisotropy = renderer.capabilities.getMaxAnisotropy();

    const scene = new THREE.Scene();
    const camera = new THREE.PerspectiveCamera(32, 1, .1, 60);
    scene.add(new THREE.HemisphereLight(0xffffff, 0x8899aa, .9));
    const key = new THREE.DirectionalLight(0xffffff, .9);
    key.position.set(3, 4, 5);
    scene.add(key);
    const rim = new THREE.DirectionalLight(0xffffff, .35);
    rim.position.set(-4, 2, -3);
    scene.add(rim);

    const model = buildModel(spec, tex);
    const box = new THREE.Box3().setFromObject(model);
    const size = box.getSize(new THREE.Vector3());
    model.position.sub(box.getCenter(new THREE.Vector3()));
    const pivot = new THREE.Group();
    pivot.add(model);
    scene.add(pivot);

    // Мягкая тень под моделью
    const sc = document.createElement('canvas');
    sc.width = sc.height = 256;
    const sg = sc.getContext('2d');
    const grad = sg.createRadialGradient(128, 128, 0, 128, 128, 128);
    grad.addColorStop(0, 'rgba(0,0,0,.5)');
    grad.addColorStop(1, 'rgba(0,0,0,0)');
    sg.fillStyle = grad;
    sg.fillRect(0, 0, 256, 256);
    const shadow = new THREE.Mesh(
      new THREE.PlaneGeometry(3.4, 3.4),
      new THREE.MeshBasicMaterial({ map: new THREE.CanvasTexture(sc), transparent: true, depthWrite: false })
    );
    shadow.rotation.x = -Math.PI / 2;
    shadow.position.y = -size.y / 2 - .03;
    scene.add(shadow);

    // Подгонка камеры под размер окна
    const radius = size.length() / 2;
    function resize() {
      const w = wrap.clientWidth || 1, h = wrap.clientHeight || 1;
      renderer.setSize(w, h, false);
      camera.aspect = w / h;
      const v = camera.fov * Math.PI / 180;
      const hf = 2 * Math.atan(Math.tan(v / 2) * camera.aspect);
      const dist = radius * 1.08 / Math.sin(Math.min(v, hf) / 2);
      camera.position.set(0, size.y * .08, dist);
      camera.lookAt(0, 0, 0);
      camera.updateProjectionMatrix();
    }
    let ro = null;
    if (typeof ResizeObserver === 'function') { ro = new ResizeObserver(resize); ro.observe(wrap); }
    else window.addEventListener('resize', resize);
    resize();

    const hint = document.createElement('span');
    hint.className = 'viewer__hint';
    hint.textContent = 'Потяните, чтобы повернуть';
    wrap.append(hint);
    msg.remove();

    // Вращение мышью и пальцем
    let rotY = -.5, rotX = .1, vel = 0, drag = false, lx = 0, ly = 0, auto = !reduceMotion, timer = 0;
    const down = (e) => {
      drag = true; auto = false; clearTimeout(timer);
      lx = e.clientX; ly = e.clientY;
      try { canvas.setPointerCapture(e.pointerId); } catch (_) { /* не критично */ }
      hint.classList.add('is-off');
    };
    const move = (e) => {
      if (!drag) return;
      const dx = e.clientX - lx, dy = e.clientY - ly;
      lx = e.clientX; ly = e.clientY;
      rotY += dx * .01;
      vel = dx * .01;
      if (e.pointerType === 'mouse') rotX = Math.max(-.5, Math.min(.5, rotX + dy * .005));
    };
    const up = () => {
      if (!drag) return;
      drag = false;
      if (!reduceMotion) timer = setTimeout(() => { auto = true; }, 2500);
    };
    canvas.addEventListener('pointerdown', down);
    canvas.addEventListener('pointermove', move);
    canvas.addEventListener('pointerup', up);
    canvas.addEventListener('pointercancel', up);

    let raf = 0, alive = true;
    const frame = () => {
      if (!alive) return;
      if (!drag) {
        if (auto) vel += (.006 - vel) * .04; else vel *= .94;
        rotY += vel;
      }
      pivot.rotation.y = rotY;
      pivot.rotation.x = rotX;
      renderer.render(scene, camera);
      raf = requestAnimationFrame(frame);
    };
    frame();

    return {
      destroy() {
        alive = false;
        cancelAnimationFrame(raf);
        clearTimeout(timer);
        if (ro) ro.disconnect(); else window.removeEventListener('resize', resize);
        scene.traverse((o) => {
          if (o.geometry) o.geometry.dispose();
          if (o.material) [].concat(o.material).forEach((m) => { if (m.map) m.map.dispose(); m.dispose(); });
        });
        renderer.dispose();
        canvas.remove();
        hint.remove();
      },
    };
  }

  // Публичный вход: показывает модель внутри элемента host
  function mount(host, spec) {
    const wrap = document.createElement('div');
    wrap.className = 'viewer';
    const msg = document.createElement('div');
    msg.className = 'viewer__msg';
    msg.textContent = 'Загрузка 3D…';
    wrap.append(msg);
    host.append(wrap);

    let dead = false, inst = null;
    loadThree()
      .then(() => (dead ? null : start(wrap, spec, msg)))
      .then((i) => { if (dead) { if (i) i.destroy(); } else inst = i; })
      .catch(() => { if (!dead) msg.textContent = 'Не удалось загрузить 3D. Проверьте подключение к интернету.'; });

    return {
      destroy() {
        dead = true;
        if (inst) inst.destroy();
        wrap.remove();
      },
    };
  }

  window.SPViewer = { mount, _build: buildModel, _demo: demoTexture };
})();
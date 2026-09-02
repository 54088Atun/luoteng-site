/**
 * 陆筒工作室 - 粒子背景特效
 * 浮游粒子 + 节日烟花彩蛋
 */
(function() {
    'use strict';

    var container = document.querySelector('.bg-particles');
    if (!container) return;

    var canvas = document.createElement('canvas');
    var ctx = canvas.getContext('2d');
    var W, H;
    var particles = [];
    var fireworks = [];
    var MAX_PARTICLES = 55;
    var animId;

    /* ---- 颜色板 ---- */
    var PALETTE = [
        'rgba(140,180,197,',   // 蓝灰 accent
        'rgba(201,169,110,',   // 金色 accent2
        'rgba(255,182,193,',   // 粉
        'rgba(255,223,186,',   // 杏
        'rgba(186,220,255,',   // 淡蓝
        'rgba(220,200,255,',   // 淡紫
        'rgba(255,200,180,',   // 蜜瓜
    ];

    function rand(min, max) { return Math.random() * (max - min) + min; }
    function randInt(min, max) { return Math.floor(rand(min, max + 1)); }
    function pick(arr) { return arr[randInt(0, arr.length - 1)]; }

    /* ---- 浮游粒子 ---- */
    function spawnParticle() {
        if (particles.length >= MAX_PARTICLES) return;
        var ci = randInt(0, PALETTE.length - 1);
        particles.push({
            x: rand(0, W),
            y: rand(0, H),
            r: rand(1.2, 3.5),
            vx: rand(-0.25, 0.25),
            vy: rand(-0.35, -0.08),
            alpha: rand(0.15, 0.45),
            colorIdx: ci,
            pulseSpeed: rand(0.005, 0.02),
            pulseOffset: rand(0, Math.PI * 2)
        });
    }

    function updateParticles() {
        for (var i = particles.length - 1; i >= 0; i--) {
            var p = particles[i];
            p.x += p.vx;
            p.y += p.vy;
            p.alpha = 0.15 + Math.sin(Date.now() * p.pulseSpeed + p.pulseOffset) * 0.12 + 0.12;

            if (p.y < -20 || p.x < -20 || p.x > W + 20) {
                particles[i] = {
                    x: rand(0, W),
                    y: H + 20,
                    r: p.r,
                    vx: rand(-0.25, 0.25),
                    vy: rand(-0.35, -0.08),
                    alpha: rand(0.15, 0.45),
                    colorIdx: p.colorIdx,
                    pulseSpeed: p.pulseSpeed,
                    pulseOffset: p.pulseOffset
                };
            }
        }
    }

    /* ---- 烟花 ---- */
    function spawnFirework(x, y, count) {
        count = count || randInt(18, 35);
        var ci = randInt(0, PALETTE.length - 1);
        for (var i = 0; i < count; i++) {
            var angle = rand(0, Math.PI * 2);
            var speed = rand(2.5, 7);
            fireworks.push({
                x: x,
                y: y,
                vx: Math.cos(angle) * speed,
                vy: Math.sin(angle) * speed,
                life: 1,
                decay: rand(0.008, 0.025),
                r: rand(1.5, 3.5),
                colorIdx: ci
            });
        }
    }

    function updateFireworks() {
        for (var i = fireworks.length - 1; i >= 0; i--) {
            var f = fireworks[i];
            f.x += f.vx;
            f.y += f.vy;
            f.vy += 0.04;
            f.life -= f.decay;
            if (f.life <= 0) {
                fireworks.splice(i, 1);
            }
        }
    }

    /* ---- 渲染 ---- */
    function draw() {
        ctx.clearRect(0, 0, W, H);

        // 浮游粒子
        for (var i = 0; i < particles.length; i++) {
            var p = particles[i];
            ctx.beginPath();
            ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2);
            ctx.fillStyle = PALETTE[p.colorIdx] + p.alpha + ')';
            ctx.fill();
        }

        // 烟花
        for (var j = 0; j < fireworks.length; j++) {
            var f = fireworks[j];
            ctx.beginPath();
            ctx.arc(f.x, f.y, f.r, 0, Math.PI * 2);
            ctx.fillStyle = PALETTE[f.colorIdx] + f.life + ')';
            ctx.fill();
        }
    }

    function loop() {
        updateParticles();
        updateFireworks();
        draw();
        animId = requestAnimationFrame(loop);
    }

    /* ---- 自动放烟花 ---- */
    function autoFirework() {
        spawnFirework(rand(W * 0.15, W * 0.85), rand(H * 0.1, H * 0.7));
        setTimeout(autoFirework, rand(3500, 9000));
    }

    /* ---- Logo 点击放烟花 ---- */
    function bindLogoFirework() {
        var logos = document.querySelectorAll('.hero-logo, .nav-logo img');
        for (var i = 0; i < logos.length; i++) {
            logos[i].addEventListener('click', function(e) {
                var rect = this.getBoundingClientRect();
                var cx = rect.left + rect.width / 2;
                var cy = rect.top + rect.height / 2;
                for (var k = 0; k < 3; k++) {
                    setTimeout(function(x, y) {
                        spawnFirework(x, y, randInt(22, 40));
                    }.bind(null, cx + rand(-30, 30), cy + rand(-30, 30)), k * 120);
                }
            });
        }
    }

    /* ---- 初始化 ---- */
    function resize() {
        W = window.innerWidth;
        H = window.innerHeight;
        canvas.width = W;
        canvas.height = H;
    }

    function init() {
        container.appendChild(canvas);
        canvas.style.cssText = 'position:absolute;top:0;left:0;width:100%;height:100%;pointer-events:none';
        resize();
        window.addEventListener('resize', function() {
            resize();
            particles = [];
        });

        // 填充浮游粒子
        for (var i = 0; i < MAX_PARTICLES; i++) {
            spawnParticle();
        }

        // 首次加载放一波烟花
        setTimeout(function() {
            spawnFirework(W * 0.3, H * 0.35, 30);
            spawnFirework(W * 0.7, H * 0.30, 28);
        }, 600);

        setTimeout(function() {
            spawnFirework(W * 0.5, H * 0.45, 32);
        }, 1100);

        // 绑定 Logo 点击
        bindLogoFirework();

        // 自动烟花循环
        setTimeout(autoFirework, rand(6000, 12000));

        loop();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();

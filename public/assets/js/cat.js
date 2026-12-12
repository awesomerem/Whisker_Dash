/* Whisker Dash — the cat, drawn on a canvas. Shared by the game, the shop and the dashboard. */
(function (root) {
  'use strict';

  /**
   * Draw the cat standing at (o.x, o.y) = feet position.
   * skin: {body, dark, cream, accessory}
   * o: {x, y, t (leg phase), time (seconds, for tail/blink), air, vy, dead, running, scale}
   */
  function draw(ctx, skin, o) {
    var body = skin.body, dark = skin.dark, cream = skin.cream, acc = skin.accessory || 'none', bulky = !!(+skin.bulky), patch = skin.patch || null;
    var time = o.time || 0, t = o.t || 0, air = !!o.air, dead = !!o.dead, running = !!o.running;
    var stretch = air ? Math.max(-0.12, Math.min(0.12, -(o.vy || 0) / 9000)) : 0;
    ctx.save();
    ctx.translate(o.x + 28, o.y);
    if (o.scale) ctx.scale(o.scale, o.scale);
    if (dead) ctx.rotate(-0.25);
    ctx.scale(1 - stretch, 1 + stretch);
    if (!air) { ctx.fillStyle = 'rgba(0,0,0,.18)'; ctx.beginPath(); ctx.ellipse(0, 1, 28, 5, 0, 0, 7); ctx.fill(); }

    var legA = air ? 0.9 : Math.sin(t) * 0.9, legB = air ? -0.9 : -Math.sin(t) * 0.9;

    // tail
    ctx.strokeStyle = body; ctx.lineWidth = bulky ? 12 : 9; ctx.lineCap = 'round';
    var tw = Math.sin(time * 9) * 8;
    ctx.beginPath(); ctx.moveTo(-22, -26); ctx.quadraticCurveTo(-48, -30 + tw, -42, -58 + tw * 0.5); ctx.stroke();
    ctx.strokeStyle = dark;
    ctx.beginPath(); ctx.moveTo(-42, -52 + tw * 0.5); ctx.lineTo(-42, -58 + tw * 0.5); ctx.stroke();

    function leg(px, ang, col) {
      ctx.save(); ctx.translate(px, -14); ctx.rotate(ang);
      ctx.fillStyle = col; var lw = bulky ? 13 : 10; ctx.beginPath(); ctx.roundRect(-lw / 2, 0, lw, 16, 5); ctx.fill();
      ctx.fillStyle = cream; ctx.beginPath(); ctx.ellipse(1, 15, 7, 4, 0, 0, 7); ctx.fill();
      ctx.restore();
    }
    leg(-16, legB, dark); leg(14, legA, dark);

    // body
    ctx.fillStyle = body; ctx.beginPath(); ctx.ellipse(-2, bulky ? -27 : -26, bulky ? 30 : 27, bulky ? 21 : 17, 0, 0, 7); ctx.fill();
    if (patch) { ctx.fillStyle = patch; ctx.beginPath(); ctx.ellipse(-12, -32, 9, 7, -0.3, 0, 7); ctx.fill(); }
    ctx.fillStyle = cream; ctx.beginPath(); ctx.ellipse(6, -20, 15, 9, 0, 0, 7); ctx.fill();
    ctx.strokeStyle = dark; ctx.lineWidth = 3;
    for (var i = -16; i <= 4; i += 9) { ctx.beginPath(); ctx.moveTo(i, -42); ctx.lineTo(i + 2, -34); ctx.stroke(); }
    leg(-6, legA, body); leg(20, legB, body);

    // scarf (around the neck, behind the head)
    if (acc === 'scarf') {
      var fl = Math.sin(time * 10) * 3;
      ctx.fillStyle = '#e63946';
      ctx.beginPath(); ctx.moveTo(4, -36); ctx.lineTo(-18, -30 + fl); ctx.lineTo(-18, -24 + fl); ctx.lineTo(6, -28); ctx.closePath(); ctx.fill();
      ctx.beginPath(); ctx.ellipse(13, -33, 11, 6, 0.5, 0, 7); ctx.fill();
      ctx.strokeStyle = '#ffd6d9'; ctx.lineWidth = 2;
      ctx.beginPath(); ctx.moveTo(8, -37); ctx.lineTo(10, -30); ctx.moveTo(14, -38); ctx.lineTo(16, -31); ctx.stroke();
    }

    // head
    ctx.save(); ctx.translate(24, -40 + (running ? Math.sin(t * 2) * 1.2 : 0)); if (air) ctx.rotate(-0.12);
    ctx.fillStyle = body; ctx.beginPath(); ctx.arc(0, 0, bulky ? 18 : 16, 0, 7); ctx.fill();
    if (patch) { ctx.fillStyle = patch; ctx.beginPath(); ctx.ellipse(-7, -9, 6, 5, 0.3, 0, 7); ctx.fill(); ctx.fillStyle = body; }
    ctx.beginPath(); ctx.moveTo(-14, -6); ctx.lineTo(-11, -22); ctx.lineTo(-1, -13); ctx.closePath(); ctx.fill();
    ctx.beginPath(); ctx.moveTo(14, -6); ctx.lineTo(11, -22); ctx.lineTo(1, -13); ctx.closePath(); ctx.fill();
    ctx.fillStyle = '#ffb3b3';
    ctx.beginPath(); ctx.moveTo(-11, -8); ctx.lineTo(-10, -17); ctx.lineTo(-4, -12); ctx.closePath(); ctx.fill();
    ctx.beginPath(); ctx.moveTo(11, -8); ctx.lineTo(10, -17); ctx.lineTo(4, -12); ctx.closePath(); ctx.fill();
    ctx.fillStyle = cream; ctx.beginPath(); ctx.ellipse(5, 5, 9, 7, 0, 0, 7); ctx.fill();

    // eyes
    if (dead) {
      ctx.strokeStyle = '#222'; ctx.lineWidth = 2.5;
      [[-5, -2], [9, -2]].forEach(function (p) { ctx.beginPath(); ctx.moveTo(p[0] - 3, p[1] - 3); ctx.lineTo(p[0] + 3, p[1] + 3); ctx.moveTo(p[0] + 3, p[1] - 3); ctx.lineTo(p[0] - 3, p[1] + 3); ctx.stroke(); });
    } else {
      var blink = (time % 3.2) < 0.12;
      ctx.fillStyle = '#222';
      if (blink) { ctx.fillRect(-8, -2, 6, 2); ctx.fillRect(6, -2, 6, 2); }
      else {
        ctx.beginPath(); ctx.ellipse(-5, -2, 3, 4, 0, 0, 7); ctx.ellipse(9, -2, 3, 4, 0, 0, 7); ctx.fill();
        ctx.fillStyle = '#fff'; ctx.beginPath(); ctx.arc(-4, -4, 1.1, 0, 7); ctx.arc(10, -4, 1.1, 0, 7); ctx.fill();
      }
    }
    ctx.fillStyle = '#e46a7a'; ctx.beginPath(); ctx.moveTo(2, 3); ctx.lineTo(8, 3); ctx.lineTo(5, 7); ctx.closePath(); ctx.fill();
    ctx.strokeStyle = '#222'; ctx.lineWidth = 1.2;
    ctx.beginPath(); ctx.moveTo(5, 7); ctx.lineTo(5, 9); ctx.moveTo(5, 9); ctx.quadraticCurveTo(2, 12, -1, 10); ctx.moveTo(5, 9); ctx.quadraticCurveTo(8, 12, 11, 10); ctx.stroke();
    ctx.strokeStyle = 'rgba(40,30,20,.7)'; ctx.lineWidth = 1;
    ctx.beginPath(); ctx.moveTo(-2, 6); ctx.lineTo(-17, 3); ctx.moveTo(-2, 8); ctx.lineTo(-17, 10);
    ctx.moveTo(14, 6); ctx.lineTo(28, 3); ctx.moveTo(14, 8); ctx.lineTo(28, 10); ctx.stroke();

    // accessories (head space)
    if (acc === 'crown') {
      ctx.fillStyle = '#ffd23f'; ctx.strokeStyle = '#b8860b'; ctx.lineWidth = 1.5;
      ctx.beginPath(); ctx.moveTo(-9, -13); ctx.lineTo(-12, -28); ctx.lineTo(-5, -21); ctx.lineTo(0, -31); ctx.lineTo(5, -21); ctx.lineTo(12, -28); ctx.lineTo(9, -13); ctx.closePath(); ctx.fill(); ctx.stroke();
      ctx.fillStyle = '#e63946'; ctx.beginPath(); ctx.arc(0, -19, 2, 0, 7); ctx.fill();
    } else if (acc === 'hat') {
      ctx.fillStyle = dark;
      ctx.beginPath(); ctx.ellipse(0, -12, 19, 5, -0.05, 0, 7); ctx.fill();
      ctx.beginPath(); ctx.moveTo(-12, -13); ctx.quadraticCurveTo(-6, -30, 8, -44); ctx.quadraticCurveTo(10, -28, 12, -13); ctx.closePath(); ctx.fill();
      ctx.fillStyle = '#ffe14d'; ctx.beginPath(); ctx.arc(-1, -24, 2.2, 0, 7); ctx.fill();
    } else if (acc === 'shades') {
      ctx.fillStyle = '#111';
      ctx.beginPath(); ctx.roundRect(-11, -7, 12, 8, 3); ctx.fill();
      ctx.beginPath(); ctx.roundRect(4, -7, 12, 8, 3); ctx.fill();
      ctx.fillRect(0, -5, 5, 2);
      ctx.fillStyle = 'rgba(255,255,255,.55)'; ctx.fillRect(-9, -6, 4, 1.5); ctx.fillRect(6, -6, 4, 1.5);
    } else if (acc === 'bow') {
      ctx.fillStyle = '#ff6fb5';
      ctx.beginPath(); ctx.moveTo(-9, -14); ctx.lineTo(-19, -20); ctx.lineTo(-19, -8); ctx.closePath(); ctx.fill();
      ctx.beginPath(); ctx.moveTo(-9, -14); ctx.lineTo(1, -20); ctx.lineTo(1, -8); ctx.closePath(); ctx.fill();
      ctx.fillStyle = '#d63384'; ctx.beginPath(); ctx.arc(-9, -14, 3, 0, 7); ctx.fill();
    }
    ctx.restore();
    ctx.restore();
  }

  root.WDCat = { draw: draw };
})(window);

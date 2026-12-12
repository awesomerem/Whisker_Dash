<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<section class="hero">
  <div>
    <h1>Dodge. Dash. <em>Rank up.</em></h1>
    <p class="lead">Whisker Dash is an endless runner: your cat sprints, the world speeds up, and the obstacles keep coming. Every run is verified by the server, so the leaderboard is fair.</p>
    <p><a class="btn lg" href="<?= site_url('register') ?>">Start your 7-day free trial</a> <a class="btn ghost lg" href="<?= site_url('leaderboard') ?>">See the leaderboard</a></p>
    <p class="small dim">No card needed. Access cards are prototype codes — no real money.</p>
  </div>
  <canvas id="heroCat" width="440" height="300" aria-label="A running cat"></canvas>
</section>

<h2>Pick a plan</h2>
<div class="grid g3" style="margin-bottom:30px">
<?php foreach ($plans as $key => $p): ?>
  <div class="card plan <?= $key === 'regular' ? 'pop' : '' ?>">
    <h3><?= e($p['name']) ?> <?= $p['badge'] ? '<span class="badge premium">' . e($p['badge']) . '</span>' : '' ?></h3>
    <div class="price"><?= $p['price'] > 0 ? e(config('Plans')->currency . $p['price']) . ' <small>/ 30 days</small>' : 'Free' ?></div>
    <ul>
      <li class="<?= $p['runs_per_day'] === null ? '' : 'no' ?>"><?= $p['runs_per_day'] === null ? 'Unlimited runs' : (int) $p['runs_per_day'] . ' runs per day' ?></li>
      <li><?= $p['league'] === 'paid' ? 'Paid league' : 'Free league' ?> leaderboard</li>
      <li class="<?= $p['full_rankings'] ? '' : 'no' ?>">Full rankings and your own rank</li>
      <li class="<?= $p['chat_post'] ? '' : 'no' ?>">Post in global chat <?= $p['chat_post'] ? '' : '(read only)' ?></li>
      <li class="<?= $p['buy_skins'] ? '' : 'no' ?>">Buy skins with Paw Coins</li>
      <li class="<?= $p['all_skins'] ? '' : 'no' ?>">Use every skin while subscribed</li>
    </ul>
  </div>
<?php endforeach ?>
</div>
<p class="muted">Plans are paid with prepaid <b>access cards</b>: each card adds 30 days (720 hours) of time, whether or not you are logged in.</p>

<h2 style="margin-top:30px">Top players right now</h2>
<div class="card"><?= view('partials/boardset', ['boards' => $boards]) ?></div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script>
(function(){var c=document.getElementById('heroCat');if(!c)return;var x=c.getContext('2d'),t=0;
var skin={body:'#f0913a',dark:'#c96f1e',cream:'#fff1de',accessory:'bow'};
function f(){t+=.03;x.clearRect(0,0,440,300);x.fillStyle='#2a2347';x.fillRect(0,230,440,70);
x.fillStyle='#4a3f7a';for(var i=0;i<8;i++){x.fillRect(((i*70-t*600)%490+490)%490-40,238,40,4);}
WDCat.draw(x,skin,{x:150,y:230,t:t*14,time:t,running:true,scale:1.8});requestAnimationFrame(f);}f();})();
</script>
<?= $this->endSection() ?>

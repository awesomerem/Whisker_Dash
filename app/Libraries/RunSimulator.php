<?php

namespace App\Libraries;

/**
 * Server-side replay of a Whisker Dash run (rules version 2).
 *
 * Mirrors public/assets/js/sim.js exactly (same constants, same order of
 * operations, same random draws). The browser plays the game; the server
 * re-simulates it from (seed + input log + the power-ups it issued) and trusts
 * only its own result.
 *
 * Input events: 1 = jump pressed, 0 = jump released, 2 = use slow-motion.
 */
final class RunSimulator
{
    public const VERSION   = 2;
    public const TICK_RATE = 120;
    public const MAX_TICKS = 216000;   // 30 minutes

    private const DT     = 1 / 120;
    private const W      = 900;
    private const GROUND = 330;
    private const CAT_X  = 110;
    private const CAT_W  = 56;

    private const STEP_PCT    = 14.4;   // +4% of the 360 base speed per 100 points
    private const SPEED_CAP   = 1440.0; // 400% of base
    private const CAP_STEPS   = 38;
    private const SLOW_TICKS  = 360;
    private const NEAR_PX     = 8;
    private const WASTE_X     = self::CAT_X + self::CAT_W + 700;
    private const RECOVER     = 0.6;
    private const SPECIAL_FROM = 4;

    private const TYPES = [
        'crate'  => [42, 42],
        'cone'   => [36, 52],
        'bush'   => [64, 36],
        'tall'   => [40, 74],
        'double' => [86, 42],
        'wall'   => [46, 140],
        'car'    => [150, 54],
        'dog'    => [58, 40],
    ];

    /** @var int xorshift32 state */
    private int $rng;

    // simulation state (kept as properties so the helper methods can share it)
    private float $time = 0.0;
    private float $speed = 360.0;
    private int $score = 0;
    private int $scoreQ = 0;
    private int $slow = 0;
    private float $spawnTimer = 1.1;
    private float $dogTimer = 0.0;
    private float $dogDm = 0.5;
    private string $nextName = 'crate';
    private int $spawned = 0;
    /** @var list<array<string,mixed>> */
    private array $obstacles = [];

    private function rnd(): float
    {
        $x = $this->rng;
        $x = ($x ^ (($x << 13) & 0xFFFFFFFF)) & 0xFFFFFFFF;
        $x = ($x ^ ($x >> 17)) & 0xFFFFFFFF;
        $x = ($x ^ (($x << 5) & 0xFFFFFFFF)) & 0xFFFFFFFF;
        $this->rng = $x;

        return $x / 4294967296.0;
    }

    /**
     * @param list<array{0:int,1:int}> $inputs [[tick, event], ...] sorted by tick
     * @param array{shield?:int,slow?:int,startScore?:int,startTime?:float} $opts shield/slow are issued by the server;
     *                                                                           startScore/startTime exist for tests only
     *
     * @return array{dead:bool,ticks:int,score:int,spawned:int,max_speed:int,cause:?string,dogs:int,near_misses:int,max_streak:int,shield_used:int,slow_used:int}
     */
    public static function replay(int $seed, array $inputs, int $maxTicks = self::MAX_TICKS, array $opts = []): array
    {
        return (new self())->run($seed, $inputs, $maxTicks, $opts);
    }

    private function overDrive(): int
    {
        return max(0, intdiv($this->score, 100) - self::CAP_STEPS);
    }

    private function scheduleDog(): void
    {
        $over          = $this->overDrive();
        $lo            = max(2.0, 5 - $over * 0.1);
        $span          = max(3.0, 9 - $over * 0.2);
        $this->dogTimer = $lo + $this->rnd() * $span;
        $this->dogDm    = 0.5 + $this->rnd() * 0.5;
    }

    private static function isSpecial(string $n): bool
    {
        return $n === 'wall' || $n === 'car';
    }

    private function pickType(string $prev): string
    {
        $avail = ['crate', 'cone', 'bush'];
        if ($this->time >= 30) {
            $avail[] = 'tall';
        }
        if ($this->time >= 60) {
            $avail[] = 'double';
        }
        if ($this->time >= self::SPECIAL_FROM && ! self::isSpecial($prev)) {
            if ($this->rnd() < 0.22) {
                return $this->rnd() < 0.5 ? 'wall' : 'car';
            }
        }

        return $avail[(int) floor($this->rnd() * count($avail))];
    }

    private function worldSpeed(): float
    {
        return $this->speed * ($this->slow > 0 ? 0.5 : 1);
    }

    private function crowdsDog(float $x, int $w): bool
    {
        $v     = $this->worldSpeed();
        $front = self::CAT_X + self::CAT_W;
        $enterN = ($x - $front) / $v;
        $exitN  = ($x + $w - self::CAT_X) / $v;
        foreach ($this->obstacles as $d) {
            if (! $d['dog'] || $d['scored']) {
                continue;
            }
            $vd     = $v * (1 + $d['dm']);
            $enterD = max(0, $d['x'] - $front) / $vd;
            $exitD  = ($d['x'] + $d['w'] - self::CAT_X) / $vd;
            if ($enterN < $exitD + self::RECOVER && $enterD < $exitN + self::RECOVER) {
                return true;
            }
        }

        return false;
    }

    private function crowdsRegular(float $x, int $w, float $vdm): bool
    {
        $v      = $this->worldSpeed();
        $front  = self::CAT_X + self::CAT_W;
        $vd     = $v * (1 + $vdm);
        $enterD = max(0, $x - $front) / $vd;
        $exitD  = ($x + $w - self::CAT_X) / $vd;
        foreach ($this->obstacles as $o) {
            if ($o['dog'] || $o['scored']) {
                continue;
            }
            $enterO = max(0, $o['x'] - $front) / $v;
            $exitO  = ($o['x'] + $o['w'] - self::CAT_X) / $v;
            if ($exitO < 0) {
                continue;
            }
            if ($enterD < $exitO + self::RECOVER && $enterO < $exitD + self::RECOVER) {
                return true;
            }
        }

        return false;
    }

    private function spawn(): void
    {
        $name = $this->nextName;
        [$w, $h] = self::TYPES[$name];
        $x = (float) (self::W + 40);
        if ($this->crowdsDog($x, $w)) {
            $this->spawnTimer = 0.15;

            return;
        }
        $this->obstacles[] = ['x' => $x, 'w' => $w, 'h' => $h, 'name' => $name, 'dog' => false, 'dm' => 0.0, 'scored' => false, 'mc' => 1e9];
        $this->spawned++;
        $next           = $this->pickType($name);
        $this->nextName = $next;
        $over           = $this->overDrive();
        $gapUp          = max(0.6, 1 - 0.01 * $over);
        $minGap         = $this->speed * 0.78 * $gapUp + 160;
        if (self::isSpecial($name) || self::isSpecial($next)) {
            $minGap = $this->speed * 0.95 + 220;
        }
        $hi    = max(50.0, max(100.0, 330 - $this->time * 2.5) - $over * 2);
        $extra = 40 + $this->rnd() * ($hi - 40);
        $this->spawnTimer = ($minGap + $extra) / $this->speed;
    }

    private function spawnDog(): void
    {
        [$w, $h] = self::TYPES['dog'];
        $dm = $this->dogDm;
        $x  = self::W + $this->speed * (1 + $dm) * 0.6;
        if ($this->crowdsRegular($x, $w, $dm)) {
            $this->dogTimer = 0.2;

            return;
        }
        $this->obstacles[] = ['x' => $x, 'w' => $w, 'h' => $h, 'name' => 'dog', 'dog' => true, 'dm' => $dm, 'scored' => false, 'mc' => 1e9];
        $this->spawned++;
        $this->scheduleDog();
    }

    private function run(int $seed, array $inputs, int $maxTicks, array $opts): array
    {
        $this->rng = $seed & 0xFFFFFFFF;
        for ($i = 0; $i < 4; $i++) {
            $this->rnd();
        }
        $shield = ! empty($opts['shield']) ? 1 : 0;
        $slowAvail = ! empty($opts['slow']) ? 1 : 0;
        if (! empty($opts['startScore'])) {
            $this->score  = (int) $opts['startScore'];
            $this->scoreQ = $this->score * 4;
        }
        if (! empty($opts['startTime'])) {
            $this->time = (float) $opts['startTime'];
        }
        $this->scheduleDog();
        $this->nextName = $this->pickType('crate');

        $dt         = self::DT;
        $ground     = (float) self::GROUND;
        $tick       = 0;
        $maxSpeed   = 360.0;
        $y          = $ground;
        $vy         = 0.0;
        $onGround   = true;
        $holding    = false;
        $jumpBuffer = 0.0;
        $dead       = false;
        $cause      = null;
        $k          = 0;
        $n          = count($inputs);
        $streak = $maxStreak = $dogs = $near = $shieldUsed = $slowUsed = $steps = 0;

        for ($t = 0; ! $dead && $t < $maxTicks; $t++) {
            while ($k < $n && $inputs[$k][0] === $t) {
                $ev = $inputs[$k][1];
                if ($ev === 1) {
                    $jumpBuffer = 0.2;
                    $holding    = true;
                } elseif ($ev === 0) {
                    $holding = false;
                    if ($vy < -380) {
                        $vy = -380.0;
                    }
                } elseif ($ev === 2) {
                    if ($slowAvail === 1 && $this->slow <= 0) {
                        $slowAvail = 0;
                        $this->slow = self::SLOW_TICKS;
                        $slowUsed  = 1;
                    }
                }
                $k++;
            }

            $tick++;
            $this->time += $dt;
            $stepsNow = intdiv($this->score, 100);
            if ($stepsNow > $steps) {
                $steps = $stepsNow;
            }
            $this->speed = min(self::SPEED_CAP, min(900.0, 360.0 + $this->time * 12) + self::STEP_PCT * $stepsNow);
            if ($this->speed > $maxSpeed) {
                $maxSpeed = $this->speed;
            }
            $ts = 1;
            if ($this->slow > 0) {
                $ts = 0.5;
                $this->slow--;
            }

            if ($jumpBuffer > 0) {
                if ($onGround || $y >= $ground - 1) {
                    $vy         = -880.0;
                    $onGround   = false;
                    $jumpBuffer = 0.0;
                    $useful     = false;
                    foreach ($this->obstacles as $o) {
                        if (! $o['scored'] && $o['x'] <= self::WASTE_X) {
                            $useful = true;
                            break;
                        }
                    }
                    if (! $useful) {
                        $streak = 0;
                    }
                } else {
                    $jumpBuffer -= $dt;
                }
            }

            $g   = ($holding && $vy < 0) ? 1900 : 2600;
            $vy += $g * $dt;
            $y  += $vy * $dt;
            if ($y >= $ground) {
                $y        = $ground;
                $vy       = 0.0;
                $onGround = true;
            }

            $this->spawnTimer -= $dt * $ts;
            if ($this->spawnTimer <= 0) {
                $this->spawn();
            }
            $this->dogTimer -= $dt;
            if ($this->dogTimer <= 0 && $this->time >= self::SPECIAL_FROM) {
                $this->spawnDog();
            }

            $v = $this->speed * $ts;
            for ($i = count($this->obstacles) - 1; $i >= 0; $i--) {
                $this->obstacles[$i]['x'] -= ($this->obstacles[$i]['dog'] ? $v * (1 + $this->obstacles[$i]['dm']) : $v) * $dt;
                $o   = $this->obstacles[$i];
                $cx1 = self::CAT_X + 8;
                $cx2 = self::CAT_X + self::CAT_W - 6;
                $cy2 = $y - 3;
                $ox1 = $o['x'] + 4;
                $ox2 = $o['x'] + $o['w'] - 4;
                $oy1 = $ground - $o['h'] + 4;
                if ($cx2 > $ox1 && $cx1 < $ox2) {
                    $clear = $oy1 - $cy2;
                    if ($clear < $o['mc']) {
                        $this->obstacles[$i]['mc'] = $clear;
                        $o['mc'] = $clear;
                    }
                    if ($cy2 > $oy1) {
                        if ($shield > 0) {
                            $shield--;
                            $shieldUsed++;
                            $streak = 0;
                            array_splice($this->obstacles, $i, 1);
                            continue;
                        }
                        $dead  = true;
                        $cause = $o['name'];
                        break;
                    }
                }
                if (! $o['scored'] && $o['x'] + $o['w'] < self::CAT_X + 4) {
                    $this->obstacles[$i]['scored'] = true;
                    $base = $o['dog'] ? 2 : 1;
                    $gain = 1;
                    if ($o['mc'] <= self::NEAR_PX) {
                        $base++;
                        $gain = 2;
                        $near++;
                    }
                    $streak += $gain;
                    if ($streak > $maxStreak) {
                        $maxStreak = $streak;
                    }
                    $m             = min(4, intdiv($streak, 10));
                    $this->scoreQ += $base * (4 + $m);
                    $this->score   = intdiv($this->scoreQ, 4);
                    if ($o['dog']) {
                        $dogs++;
                    }
                }
                if ($o['x'] + $o['w'] < -20) {
                    array_splice($this->obstacles, $i, 1);
                }
            }
        }

        return [
            'dead'        => $dead,
            'ticks'       => $tick,
            'score'       => $this->score,
            'spawned'     => $this->spawned,
            'max_speed'   => (int) floor($maxSpeed),
            'cause'       => $cause,
            'dogs'        => $dogs,
            'near_misses' => $near,
            'max_streak'  => $maxStreak,
            'shield_used' => $shieldUsed,
            'slow_used'   => $slowUsed,
        ];
    }
}

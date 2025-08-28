<?php
/**
 * Bouetou Fabrice Game of Life — PHP single-file (CLI + Web)
 *
 * Usage CLI:
 *   php life.php --width=40 --height=20 --steps=200 --random=0.25 --wrap=1 --fps=15
 *   php life.php --load=pattern.rle --steps=500 --wrap=1 --fps=12
 *
 * Usage Web (drop on a PHP server and open in a browser):
 *   life.php?w=60&h=40&random=0.20&wrap=1&interval=120
 *   life.php?load=glider.rle&wrap=1&interval=100
 *
 */

class Board
{
    private int $w;
    private int $h;
    /** @var int[][] 0 or 1 */
    private array $cells;
    private bool $wrap;

    public function __construct(int $w, int $h, bool $wrap = true)
    {
        $this->w = max(1, $w);
        $this->h = max(1, $h);
        $this->wrap = $wrap;
        $this->cells = array_fill(0, $this->h, array_fill(0, $this->w, 0));
    }

    public function width(): int { return $this->w; }
    public function height(): int { return $this->h; }

    public function set(int $x, int $y, int $val): void
    {
        if ($x < 0 || $x >= $this->w || $y < 0 || $y >= $this->h) return;
        $this->cells[$y][$x] = $val ? 1 : 0;
    }

    public function get(int $x, int $y): int
    {
        if ($this->wrap) {
            $x = ($x % $this->w + $this->w) % $this->w;
            $y = ($y % $this->h + $this->h) % $this->h;
            return $this->cells[$y][$x];
        }
        if ($x < 0 || $x >= $this->w || $y < 0 || $y >= $this->h) return 0;
        return $this->cells[$y][$x];
    }

    public function randomize(float $density = 0.2, ?int $seed = null): void
    {
        $density = max(0.0, min(1.0, $density));
        if ($seed !== null) mt_srand($seed);
        for ($y = 0; $y < $this->h; $y++) {
            for ($x = 0; $x < $this->w; $x++) {
                $this->cells[$y][$x] = (mt_rand() / mt_getrandmax()) < $density ? 1 : 0;
            }
        }
    }

    public function step(): void
    {
        $next = array_fill(0, $this->h, array_fill(0, $this->w, 0));
        for ($y = 0; $y < $this->h; $y++) {
            for ($x = 0; $x < $this->w; $x++) {
                $n = $this->neighbors($x, $y);
                $alive = $this->cells[$y][$x] === 1;
                $next[$y][$x] = ($alive && ($n === 2 || $n === 3)) || (!$alive && $n === 3) ? 1 : 0;
            }
        }
        $this->cells = $next;
    }

    private function neighbors(int $x, int $y): int
    {
        $sum = 0;
        for ($dy = -1; $dy <= 1; $dy++) {
            for ($dx = -1; $dx <= 1; $dx++) {
                if ($dx === 0 && $dy === 0) continue;
                $sum += $this->get($x + $dx, $y + $dy);
            }
        }
        return $sum;
    }

    public function toAscii(string $alive = "█", string $dead = " "): string
    {
        $out = '';
        for ($y = 0; $y < $this->h; $y++) {
            for ($x = 0; $x < $this->w; $x++) {
                $out .= $this->cells[$y][$x] ? $alive : $dead;
            }
            $out .= "\n";
        }
        return $out;
    }

    public function toArray(): array { return $this->cells; }

    public static function fromRLE(string $rle, bool $wrap = true, ?int $maxW = null, ?int $maxH = null): self
    {
        $lines = preg_split('/\r?\n/', trim($rle));
        $meta = [];
        $body = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) continue;
            if (str_contains($line, 'x') && str_contains($line, 'y')) { $meta[] = $line; }
            else { $body[] = $line; }
        }
        $header = implode(' ', $meta);
        $w = (int) (self::match('/x\s*=\s*(\d+)/', $header) ?? 0);
        $h = (int) (self::match('/y\s*=\s*(\d+)/', $header) ?? 0);
        if ($maxW) $w = min($w ?: $maxW, $maxW);
        if ($maxH) $h = min($h ?: $maxH, $maxH);
        $board = new self(max(1,$w), max(1,$h), $wrap);
        $stream = implode('', $body);
        $x = 0; $y = 0; $num = '';
        $flush = function(int $count, string $symbol) use (&$x, &$y, $board) {
            for ($i = 0; $i < $count; $i++) {
                if ($symbol === 'o') $board->set($x, $y, 1);
                $x++;
            }
        };
        for ($i = 0; $i < strlen($stream); $i++) {
            $ch = $stream[$i];
            if (ctype_digit($ch)) { $num .= $ch; continue; }
            $count = ($num === '') ? 1 : (int)$num; $num = '';
            if ($ch === 'b' || $ch === 'o') { $flush($count, $ch); }
            elseif ($ch === '$') { $y += $count; $x = 0; }
            elseif ($ch === '!') { break; }
        }
        return $board;
    }

    private static function match(string $regex, string $text): ?string
    {
        if (preg_match($regex, $text, $m)) return $m[1];
        return null;
    }
}

function cli_run(array $argv): void
{
    $opts = getopt('', ['width::', 'height::', 'steps::', 'random::', 'wrap::', 'fps::', 'load::']);
    $w = (int)($opts['width'] ?? 60);
    $h = (int)($opts['height'] ?? 30);
    $steps = (int)($opts['steps'] ?? 200);
    $density = isset($opts['random']) ? floatval($opts['random']) : 0.22;
    $wrap = (bool)intval($opts['wrap'] ?? 1);
    $fps = max(1, (int)($opts['fps'] ?? 12));
    $load = $opts['load'] ?? null;

    $seed = crc32(json_encode([$w,$h,$density,$wrap,$load]));

    if ($load && file_exists($load)) {
        $rle = file_get_contents($load);
        $board = Board::fromRLE($rle, $wrap, $w, $h);
    } else {
        $board = new Board($w, $h, $wrap);
        $board->randomize($density, $seed);
    }

    $alive = "█"; $dead = " ";
    for ($i = 0; $i < $steps; $i++) {
        echo "\033[H\033[J"; // clear
        echo "Conway — Game of Life | {$w}x{$h} | step $i | wrap=" . ($wrap?'on':'off') . "\n";
        echo $board->toAscii($alive, $dead);
        usleep((int)(1_000_000 / $fps));
        $board->step();
    }
}

function web_run(): void
{
    header('Content-Type: text/html; charset=utf-8');
    $w = isset($_GET['w']) ? (int)$_GET['w'] : 80;
    $h = isset($_GET['h']) ? (int)$_GET['h'] : 40;
    $density = isset($_GET['random']) ? (float)$_GET['random'] : 0.18;
    $wrap = isset($_GET['wrap']) ? (bool)intval($_GET['wrap']) : true;
    $interval = isset($_GET['interval']) ? max(20, (int)$_GET['interval']) : 120; // ms
    $load = $_GET['load'] ?? '';

    $seed = crc32(json_encode([$w,$h,$density,$wrap,$load]));

    if ($load && is_file($load)) {
        $rle = file_get_contents($load);
        $board = Board::fromRLE($rle, $wrap, $w, $h);
    } else {
        $board = new Board($w, $h, $wrap);
        $board->randomize($density, $seed);
    }

    $grid = $board->toArray();
    $payload = json_encode(['w'=>$w,'h'=>$h,'wrap'=>$wrap,'grid'=>$grid,'interval'=>$interval]);
    echo "<!doctype html><html lang='fr'><head><meta charset='utf-8'>
    <meta name='viewport' content='width=device-width,initial-scale=1'>
    <title>Jeu de la Vie – PHP</title>
    <style>
      :root{--s:12px; --gap:1px;}
      body{font-family:system-ui,-apple-system,Segoe UI,Roboto,Ubuntu,Arial,sans-serif;margin:0;background:#0b0e14;color:#e6e6e6;display:flex;flex-direction:column;align-items:center;gap:12px;padding:18px}
      header{display:flex;gap:12px;align-items:center;flex-wrap:wrap}
      .grid{display:grid;grid-template-columns:repeat(var(--w),var(--s));grid-auto-rows:var(--s);gap:var(--gap)}
      .cell{width:var(--s);height:var(--s);background:#1f2430}
      .cell.live{background:#a6e22e}
      .bar{opacity:.8;font-size:12px}
      button,input,select{background:#131722;color:#e6e6e6;border:1px solid #333;border-radius:10px;padding:6px 10px}
    </style></head><body>";

    echo "<header><h1 style='margin:0'>Jeu de la Vie (PHP) By Bouetou Fabrice</h1>";
    echo "<div class='bar'>Taille: {$w}×{$h} — Wrap: ".($wrap?'on':'off')." — Intervalle: {$interval}ms</div>";
    echo "<div><button id='pause'>⏯︎ Pause/Play</button> <button id='step'>➡︎ Step</button></div>";
    echo "</header>";

    echo "<div id='grid' class='grid'></div>";

    echo "<script>
      const S = $payload;
      const root = document.documentElement;
      root.style.setProperty('--w', S.w);
      const gridEl = document.getElementById('grid');
      function draw(grid){
        gridEl.innerHTML = '';
        for(let y=0;y<S.h;y++){
          for(let x=0;x<S.w;x++){
            const d=document.createElement('div');
            d.className = 'cell'+(grid[y][x]?' live':'');
            d.dataset.x=x; d.dataset.y=y;
            d.addEventListener('click',()=>{grid[y][x]=grid[y][x]?0:1; draw(grid);});
            gridEl.appendChild(d);
          }
        }
      }
      function neighbors(grid,x,y){
        let n=0; for(let dy=-1;dy<=1;dy++) for(let dx=-1;dx<=1;dx++){
          if(dx===0&&dy===0) continue;
          let xx=x+dx, yy=y+dy;
          if(S.wrap){ xx=(xx%S.w+S.w)%S.w; yy=(yy%S.h+S.h)%S.h; }
          if(xx<0||yy<0||xx>=S.w||yy>=S.h) continue;
          n+=grid[yy][xx];
        } return n;
      }
      function step(grid){
        const next = Array.from({length:S.h}, (_,y)=>Array.from({length:S.w},(_,x)=>{
          const a=grid[y][x]===1, n=neighbors(grid,x,y);
          return (a && (n===2||n===3)) || (!a && n===3) ? 1:0;
        }));
        return next;
      }
      let grid = S.grid; let timer=null; let running=true;
      function loop(){ grid = step(grid); draw(grid); }
      function play(){ if(timer) return; timer=setInterval(loop,S.interval); }
      function pause(){ if(!timer) return; clearInterval(timer); timer=null; }
      document.getElementById('pause').onclick=()=>{ running=!running; running?play():pause(); };
      document.getElementById('step').onclick=()=>{ if(running){pause(); running=false;} loop(); };
      draw(grid); play();
    </script>";

    echo "</body></html>";
}

// ===== Entry point =====
if (php_sapi_name() === 'cli') {
    cli_run($argv);
} else {
    web_run();
}

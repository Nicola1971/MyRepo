<?php
/**
 * MyRepoPdf — tabella PDF dell'esportazione, con tFPDF (lib/tfpdf, LGPL). Dalla classe AdvancedUserPdf di AdvancedUserManager:
 * larghezza delle colonne, dimensione del testo e pagina dipendono dai dati. Una cella può essere array(testo, indirizzo).
 */
// un altro extra può aver già caricato la sua copia
if (!class_exists('tFPDF', false)) {
    require_once __DIR__ . '/lib/tfpdf/tfpdf.php';
}
if (!class_exists('TTFontFile', false)) {
    require_once __DIR__ . '/lib/tfpdf/font/unifont/ttfonts.php';
}

class MyRepoPdf extends tFPDF
{
    const SAMPLE = 300;
    const MARGIN = 12;
    const PAD = 1.5;

    private $siteName;
    private $lines;
    private $titles;
    private $waiting = array();
    private $widths = null;
    private $size = 8;
    /** width of the characters in thousandths of the size, by style */
    private $chars = array('' => array(), 'B' => array());

    public function __construct($siteName, array $lines, array $titles)
    {
        parent::__construct('P', 'mm', 'A4');
        $this->fontpath = __DIR__ . '/lib/tfpdf/font/';
        $this->AddFont('myrepo', '', 'DejaVuSansCondensed.ttf', true);
        $this->AddFont('myrepo', 'B', 'DejaVuSansCondensed-Bold.ttf', true);
        $this->siteName = $this->clean($siteName);
        $this->lines = array_map(array($this, 'clean'), $lines);
        $this->titles = array_map(array($this, 'clean'), $titles);
        $this->SetTitle($this->siteName, true);
        $this->SetMargins(self::MARGIN, self::MARGIN);
        $this->SetAutoPageBreak(false);
        $this->AliasNbPages('{nb}');
    }

    public function row(array $row)
    {
        $cells = $links = array();
        foreach (array_values($row) as $i => $cell) {
            $links[$i] = is_array($cell) && isset($cell[1]) && is_string($cell[1]) && preg_match('~^https?://~i', $cell[1]) ? $cell[1] : '';
            $cell = is_array($cell) ? (isset($cell[0]) ? $cell[0] : '') : $cell;
            $cells[$i] = $this->clean(is_scalar($cell) ? $cell : '');
        }
        if ($this->widths !== null) {
            $this->writeRow($cells, $links);
            return;
        }
        $this->waiting[] = array($cells, $links);
        if (count($this->waiting) >= self::SAMPLE) {
            $this->start();
        }
    }

    /** the content of the file */
    public function finish()
    {
        if ($this->widths === null) {
            $this->start();
        }
        return $this->Output('S');
    }

    // ------------------------------------------------------------------ layout

    private function start()
    {
        // widths in thousandths of the size of the text
        $natural = array();
        $longest = array();
        foreach ($this->titles as $i => $title) {
            $natural[$i] = $this->measure($title, 'B');
            $longest[$i] = 0;
            foreach (preg_split('/\s+/', $title) as $word) {
                $longest[$i] = max($longest[$i], $this->measure($word, 'B'));
            }
        }
        foreach ($this->waiting as $row) {
            foreach (array_intersect_key($row[0], $natural) as $i => $cell) {
                foreach (explode("\n", $cell) as $line) {
                    $natural[$i] = max($natural[$i], $this->measure($line, ''));
                    // nomi e repository non vanno spezzati a metà parola
                    foreach (preg_split('/(?<= )|(?<=[@\/,;])/u', $line, -1, PREG_SPLIT_NO_EMPTY) as $word) {
                        $longest[$i] = max($longest[$i], $this->measure(rtrim($word, ' '), ''));
                    }
                }
            }
        }
        // the first page and size where the columns fit: long texts can wrap, up to a point
        $layouts = array(array('P', 'A4', 8), array('L', 'A4', 8), array('L', 'A4', 7), array('L', 'A3', 8), array('L', 'A3', 6.5));
        foreach ($layouts as $n => $layout) {
            list($orientation, $page, $size) = $layout;
            $long = $page === 'A4' ? 297 : 420;
            $room = ($orientation === 'P' ? 210 : $long) - 2 * self::MARGIN;
            $mm = $size / 72 * 25.4 / 1000;
            $want = array();
            $least = array();
            foreach ($natural as $i => $w) {
                $want[$i] = $w * $mm + 2 * self::PAD + 0.3;
                $least[$i] = min($want[$i], max(34, min(60, $longest[$i] * $mm + 2 * self::PAD + 0.3)));
            }
            if (array_sum($least) <= $room || $n === count($layouts) - 1) {
                break;
            }
        }
        $this->size = $size;
        $this->widths = $this->share($want, $least, $room);
        $this->AddPage($orientation, $page);
        foreach ($this->waiting as $row) {
            $this->writeRow($row[0], $row[1]);
        }
        $this->waiting = array();
    }

    /** every column gets what it wants when there is room; otherwise the widest ones give way */
    private function share(array $want, array $least, $room)
    {
        $total = array_sum($want);
        if ($total <= $room) {
            return array_map(function ($w) use ($room, $total) {
                return $w * $room / $total;
            }, $want);
        }
        if (array_sum($least) > $room) {
            // too many columns for any page: all narrower
            $total = array_sum($least);
            return array_map(function ($w) use ($room, $total) {
                return $w * $room / $total;
            }, $least);
        }
        $extra = $room - array_sum($least);
        $missing = $total - array_sum($least);
        foreach ($want as $i => $w) {
            $want[$i] = $least[$i] + ($w - $least[$i]) * $extra / $missing;
        }
        return $want;
    }

    // ------------------------------------------------------------------ writing

    public function Header()
    {
        if ($this->PageNo() === 1) {
            $width = $this->GetPageWidth() - 2 * self::MARGIN;
            $this->SetTextColor(17);
            $this->writeText($this->siteName, 'B', 14, $width);
            $this->SetTextColor(70);
            foreach ($this->lines as $line) {
                $this->writeText($line, '', 9, $width);
            }
            $this->writeText(date('Y-m-d H:i'), '', 9, $width);
            $this->Ln(3);
        }
        $this->SetTextColor(17);
        $this->SetFillColor(238, 241, 244);
        $cells = array();
        foreach ($this->titles as $i => $title) {
            $cells[$i] = $this->wrap($title, 'B', $this->size, $this->widths[$i] - 2 * self::PAD);
        }
        $this->SetFont('myrepo', 'B', $this->size);
        $height = $this->lineHeight() * max(array_map('count', $cells)) + 2;
        $this->Rect(self::MARGIN, $this->GetY(), array_sum($this->widths), $height, 'F');
        $this->SetY($this->GetY() + 1);
        for ($n = 0, $max = max(array_map('count', $cells)); $n < $max; $n++) {
            $this->writeLine($cells, $n);
        }
        $this->SetY($this->GetY() + 1);
    }

    public function Footer()
    {
        $this->SetY(-self::MARGIN + 2);
        $this->SetFont('myrepo', '', 7);
        $this->SetTextColor(110);
        $this->Cell(0, 4, $this->PageNo() . ' / {nb}', 0, 0, 'R');
    }

    private function writeText($text, $style, $size, $width)
    {
        $this->SetFont('myrepo', $style, $size);
        // il titolo deve lasciare spazio alla tabella
        foreach (array_slice($this->wrap($text, $style, $size, $width - 2), 0, 6) as $line) {
            $this->Cell(0, $size * 0.5, $line, 0, 1);
        }
    }

    private function writeRow(array $row, array $links)
    {
        $cells = array();
        $max = 1;
        foreach (array_keys($this->widths) as $i) {
            $cells[$i] = $this->wrap(isset($row[$i]) ? $row[$i] : '', '', $this->size, $this->widths[$i] - 2 * self::PAD);
            $max = max($max, count($cells[$i]));
        }
        $bottom = $this->GetPageHeight() - self::MARGIN - 3;
        $height = $max * $this->lineHeight() + 1.6;
        // a row stays on one page, unless it is very high
        if ($this->GetY() + min($height, ($bottom - self::MARGIN) / 2) > $bottom) {
            $this->AddPage($this->CurOrientation, $this->CurPageSize);
        }
        $this->SetFont('myrepo', '', $this->size);
        $this->SetTextColor(17);
        $this->SetY($this->GetY() + 0.8);
        for ($n = 0; $n < $max; $n++) {
            if ($this->GetY() + $this->lineHeight() > $bottom) {
                $this->AddPage($this->CurOrientation, $this->CurPageSize);
                $this->SetFont('myrepo', '', $this->size);
                $this->SetTextColor(17);
                $this->SetY($this->GetY() + 0.8);
            }
            $this->writeLine($cells, $n, $links);
        }
        $y = $this->GetY() + 0.8;
        $this->SetDrawColor(205);
        $this->SetLineWidth(0.1);
        $this->Line(self::MARGIN, $y, self::MARGIN + array_sum($this->widths), $y);
        $this->SetY($y);
    }

    /** line number $n of every cell */
    private function writeLine(array $cells, $n, array $links = array())
    {
        $x = self::MARGIN;
        $y = $this->GetY();
        foreach ($cells as $i => $lines) {
            if (isset($lines[$n]) && $lines[$n] !== '') {
                if (!empty($links[$i])) {
                    $this->SetTextColor(14, 100, 165);
                    $this->Link($x + self::PAD, $y, $this->measure($lines[$n], '') * $this->size / 72 * 25.4 / 1000, $this->lineHeight(), $links[$i]);
                }
                $this->Text($x + self::PAD, $y + $this->lineHeight() * 0.76, $lines[$n]);
                if (!empty($links[$i])) {
                    $this->SetTextColor(17);
                }
            }
            $x += $this->widths[$i];
        }
        $this->SetY($y + $this->lineHeight());
    }

    private function lineHeight()
    {
        return $this->size * 0.46;
    }

    // ------------------------------------------------------------------ text

    /** valid UTF-8 in the range of the font, without control characters; the new lines stay */
    private function clean($text)
    {
        $text = mb_convert_encoding((string)$text, 'UTF-8', 'UTF-8');
        $text = str_replace(array("\r\n", "\r", "\t"), array("\n", "\n", ' '), $text);
        $text = preg_replace(array('/[^\P{C}\n]/u', '/[\x{10000}-\x{10FFFF}]/u'), array('', "\xEF\xBF\xBD"), $text);
        return trim(str_replace('{nb}', '{ nb}', (string)$text)); // {nb} is the number of pages
    }

    private function charWidth($char, $style)
    {
        if (!isset($this->chars[$style][$char])) {
            $code = mb_ord($char, 'UTF-8');
            $font = $this->fonts['myrepo' . $style];
            $width = isset($font['cw'][2 * $code + 1]) ? (ord($font['cw'][2 * $code]) << 8) + ord($font['cw'][2 * $code + 1]) : 0;
            // 65535: a character of no width
            $this->chars[$style][$char] = $width === 65535 ? 0 : ($width ?: $font['desc']['MissingWidth']);
        }
        return $this->chars[$style][$char];
    }

    /** in thousandths of the size of the text */
    private function measure($text, $style)
    {
        $w = 0;
        foreach ($text === '' ? array() : preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) as $char) {
            $w += $this->charWidth($char, $style);
        }
        return $w;
    }

    /** lines no wider than $width mm: broken at the spaces, or inside a word that is too long */
    private function wrap($text, $style, $size, $width)
    {
        $max = $width / ($size / 72 * 25.4 / 1000);
        $out = array();
        foreach (explode("\n", $text) as $paragraph) {
            if ($this->measure($paragraph, $style) <= $max) {
                $out[] = $paragraph;
                continue;
            }
            $line = '';
            $used = 0;
            foreach (preg_split('/(?<= )|(?<=[@\/,;])/u', $paragraph, -1, PREG_SPLIT_NO_EMPTY) as $word) {
                $w = $this->measure(rtrim($word, ' '), $style);
                if ($used + $w > $max && $line !== '') {
                    $out[] = rtrim($line);
                    $line = '';
                    $used = 0;
                }
                if ($w > $max) {
                    foreach (preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY) as $char) {
                        $c = $this->charWidth($char, $style);
                        if ($used + $c > $max && $line !== '') {
                            $out[] = $line;
                            $line = '';
                            $used = 0;
                        }
                        $line .= $char;
                        $used += $c;
                    }
                    continue;
                }
                $line .= $word;
                $used += $this->measure($word, $style);
            }
            $out[] = rtrim($line);
        }
        return $out;
    }
}

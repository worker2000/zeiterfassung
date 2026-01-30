<?php
/**
 * Sehr einfache PDF-Klasse für Zeiterfassung Export
 * Unterstützt UTF-8 und deutsche Umlaute
 */
class SimplePDF {
    private $pages = [];
    private $currentPage = 0;
    public $yPos = 50;
    public $leftMargin = 50;
    private $pageHeight = 842; // A4
    private $pageWidth = 595; // A4
    private $fontSize = 12;
    private $objects = [];
    private $fonts = [];

    public function __construct() {
        $this->addPage();
    }

    public function addPage() {
        $this->currentPage++;
        $this->pages[$this->currentPage] = [];
        $this->yPos = 50;
    }

    public function setFontSize($size) {
        $this->fontSize = $size;
    }

    public function setY($y) {
        $this->yPos = $y;
    }

    public function text($x, $y, $text) {
        // Konvertiere UTF-8 zu Latin1
        $text = $this->utf8ToLatin1($text);
        $this->pages[$this->currentPage][] = [
            'type' => 'text',
            'x' => $x,
            'y' => $y,
            'text' => $text,
            'size' => $this->fontSize
        ];
    }

    public function cell($w, $h, $text, $border = 0, $align = 'L') {
        $text = $this->utf8ToLatin1($text);
        $x = $this->leftMargin;
        $y = $this->yPos;

        // Border zeichnen
        if ($border) {
            $this->rect($x, $y, $w, $h);
        }

        // Text
        $textX = $x + 2;
        if ($align == 'C') {
            $textX = $x + ($w / 2);
        } elseif ($align == 'R') {
            $textX = $x + $w - 2;
        }

        $this->pages[$this->currentPage][] = [
            'type' => 'text',
            'x' => $textX,
            'y' => $y + $h - 3,
            'text' => $text,
            'size' => $this->fontSize,
            'align' => $align
        ];

        $this->yPos += $h;

        // Neue Seite wenn nötig
        if ($this->yPos > $this->pageHeight - 50) {
            $this->addPage();
        }
    }

    public function ln($h = 5) {
        $this->yPos += $h;
    }

    /**
     * Zeichnet eine Tabellenzeile mit mehreren Zellen
     */
    public function row($cells, $widths, $height = 6, $border = 1) {
        $x = $this->leftMargin;
        $y = $this->yPos;

        for ($i = 0; $i < count($cells); $i++) {
            $w = $widths[$i];
            $text = $this->utf8ToLatin1($cells[$i]);

            // Border zeichnen
            if ($border) {
                $this->rect($x, $y, $w, $height);
            }

            // Text (linksbündig mit 2px Padding)
            $this->pages[$this->currentPage][] = [
                'type' => 'text',
                'x' => $x + 2,
                'y' => $y + $height - 2,
                'text' => $text,
                'size' => $this->fontSize,
                'align' => 'L'
            ];

            $x += $w;
        }

        $this->yPos += $height;

        // Neue Seite wenn nötig
        if ($this->yPos > $this->pageHeight - 50) {
            $this->addPage();
        }
    }

    private function rect($x, $y, $w, $h) {
        $this->pages[$this->currentPage][] = [
            'type' => 'rect',
            'x' => $x,
            'y' => $y,
            'w' => $w,
            'h' => $h
        ];
    }

    public function line($x1, $y1, $x2, $y2) {
        $this->pages[$this->currentPage][] = [
            'type' => 'line',
            'x1' => $x1,
            'y1' => $y1,
            'x2' => $x2,
            'y2' => $y2
        ];
    }

    private function utf8ToLatin1($text) {
        return iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $text);
    }

    public function output($name = 'document.pdf') {
        $pdf = $this->buildPDF();
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
    }

    private function buildPDF() {
        $offset = 0;
        $objectOffsets = [];
        $pdf = "%PDF-1.4\n";

        // Catalog
        $offset = strlen($pdf);
        $objectOffsets[1] = $offset;
        $pdf .= "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n";

        // Pages
        $offset = strlen($pdf);
        $objectOffsets[2] = $offset;
        $pageRefs = '';
        for ($i = 1; $i <= $this->currentPage; $i++) {
            $pageRefs .= (2 + $i) . ' 0 R ';
        }
        $pdf .= "2 0 obj\n<< /Type /Pages /Kids [$pageRefs] /Count $this->currentPage >>\nendobj\n";

        // Jede Seite
        for ($i = 1; $i <= $this->currentPage; $i++) {
            $contentObjNum = 2 + $this->currentPage + $i;

            // Page Object
            $offset = strlen($pdf);
            $objectOffsets[2 + $i] = $offset;
            $pdf .= (2 + $i) . " 0 obj\n";
            $pdf .= "<< /Type /Page /Parent 2 0 R ";
            $pdf .= "/MediaBox [0 0 $this->pageWidth $this->pageHeight] ";
            $pdf .= "/Contents $contentObjNum 0 R ";
            $pdf .= "/Resources << /Font << /F1 << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> ";
            $pdf .= "/F2 << /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >> >> >> ";
            $pdf .= ">>\nendobj\n";
        }

        // Content für jede Seite
        for ($i = 1; $i <= $this->currentPage; $i++) {
            $contentObjNum = 2 + $this->currentPage + $i;
            $content = $this->buildPageContent($i);

            $offset = strlen($pdf);
            $objectOffsets[$contentObjNum] = $offset;
            $pdf .= "$contentObjNum 0 obj\n";
            $pdf .= "<< /Length " . strlen($content) . " >>\n";
            $pdf .= "stream\n";
            $pdf .= $content;
            $pdf .= "\nendstream\nendobj\n";
        }

        // xref
        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n";
        $pdf .= "0 " . (count($objectOffsets) + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        foreach ($objectOffsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        // Trailer
        $pdf .= "trailer\n";
        $pdf .= "<< /Size " . (count($objectOffsets) + 1) . " /Root 1 0 R >>\n";
        $pdf .= "startxref\n";
        $pdf .= "$xrefOffset\n";
        $pdf .= "%%EOF\n";

        return $pdf;
    }

    private function buildPageContent($pageNum) {
        $content = "BT\n";

        foreach ($this->pages[$pageNum] as $element) {
            if ($element['type'] == 'text') {
                $y = $this->pageHeight - $element['y'];

                if (isset($element['align'])) {
                    $content .= "/F1 {$element['size']} Tf\n";
                    $content .= "{$element['x']} $y Td\n";
                    $content .= "({$element['text']}) Tj\n";
                    $content .= "-{$element['x']} -$y Td\n";
                } else {
                    $content .= "/F1 {$element['size']} Tf\n";
                    $content .= "{$element['x']} $y Td\n";
                    $content .= "({$element['text']}) Tj\n";
                    $content .= "-{$element['x']} -$y Td\n";
                }
            }
        }

        $content .= "ET\n";

        // Lines und Rects
        foreach ($this->pages[$pageNum] as $element) {
            if ($element['type'] == 'line') {
                $y1 = $this->pageHeight - $element['y1'];
                $y2 = $this->pageHeight - $element['y2'];
                $content .= "{$element['x1']} $y1 m\n";
                $content .= "{$element['x2']} $y2 l\nS\n";
            } elseif ($element['type'] == 'rect') {
                $y = $this->pageHeight - $element['y'] - $element['h'];
                $content .= "{$element['x']} $y {$element['w']} {$element['h']} re\nS\n";
            }
        }

        return $content;
    }
}

<?php
/* Copyright (C) 2026 Equipment Manager
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * Stand-in for the TCPDF object while a core template draws its head or totals: every call goes
 * to the real PDF, except that
 * - the dark blue text colour of the core templates (0, 0, 60) becomes black (if wanted),
 * - the recipient address gets the bold heading "Auftraggeber" with the name below it in normal
 *   text, and the "Objektadresse" heading (added by the module) is printed bold,
 * - "Von"/"An" above the addresses and the frame around the recipient address are left out
 *   (the documents go out by e-mail, not in window envelopes),
 * like on the documents of the module. Used by the "black" and "blue" variants of the quote,
 * order and invoice templates, so they keep the layout of the core templates (and their future
 * changes) without copying their code.
 */
class EqmPdfBlackText
{
    /** Text after the bold headings of the address block ("Auftraggeber", "Objektadresse") */
    const HEADING_SUFFIX = '';

    /** @var TCPDF Real PDF */
    private $pdf;
    /** @var string Line printed bold in multi-line texts ('' = none) */
    private $boldLine;
    /** @var bool Dark blue text becomes black */
    private $blackText;
    /** @var string[] Labels above the address frames that are left out ("Von", "An") */
    private $dropLabels = array();
    /** @var string "An" label: the outlined frame drawn right after it is the recipient frame */
    private $recipientLabel = '';
    /** @var bool The last text drawn was the "An" label */
    private $afterRecipientLabel = false;
    /** @var float Lowest point of the customer address with the Objektadresse (mm, 0 = none) */
    private $addressBottom = 0.0;
    /** @var string Bold heading above the recipient name ('' = name stays as in the core) */
    private $clientHeading = '';
    /** @var bool The recipient frame was just left out: the next text is the recipient name */
    private $recipientNameNext = false;
    /** @var bool The recipient name was just drawn: the next text is the rest of the address */
    private $recipientInfoNext = false;
    /** @var string Text whose position is remembered ('' = none) */
    private $watchText = '';
    /** @var float|null Top of the first MultiCell with that text (mm, null = not printed) */
    private $watchedY = null;

    /**
     * @param TCPDF  $pdf       Real PDF
     * @param string $boldLine  Line printed bold in multi-line texts, e.g. "Objektadresse:"
     * @param bool   $blackText Dark blue text becomes black
     */
    public function __construct($pdf, $boldLine = '', $blackText = true)
    {
        $this->pdf = $pdf;
        $this->boldLine = (string) $boldLine;
        $this->blackText = (bool) $blackText;
    }

    /**
     * Heading of the address block, e.g. "Objektadresse" (same text on all documents)
     *
     * @param Translate $outputlangs Output language
     * @param string    $key         Translation key
     * @return string
     */
    public static function addressHeading($outputlangs, $key)
    {
        return $outputlangs->transnoentities($key).self::HEADING_SUFFIX;
    }

    /**
     * Address block of the head like on the documents of the module: no "Von"/"An" above the
     * addresses, no frame around the recipient address (the grey sender box stays) and the bold
     * heading "Auftraggeber" above the recipient name, which is printed in normal text
     *
     * @param Translate $outputlangs Output language
     * @return void
     */
    public function plainAddressBlock($outputlangs)
    {
        $outputlangs->load('bills');
        $this->recipientLabel = $outputlangs->transnoentities('BillTo');
        $this->dropLabels = array($outputlangs->transnoentities('BillFrom'), $this->recipientLabel);
        $outputlangs->load('equipmentmanager@equipmentmanager');
        $this->clientHeading = self::addressHeading($outputlangs, 'PdfAddressClient');
    }

    /**
     * Remember where a text is printed, e.g. the title of the bank block of an invoice
     *
     * @param string $text Exact text of the MultiCell
     * @return void
     */
    public function watchText($text)
    {
        $this->watchText = (string) $text;
        $this->watchedY = null;
    }

    /**
     * @return float|null Top of the watched text (mm), null when it was not printed
     */
    public function watchedY()
    {
        return $this->watchedY;
    }

    /**
     * Result of the core _pagehead() with the table of the first page moved down when the customer
     * address with the Objektadresse runs below the place where the table starts. The core
     * templates do the same for a shipping address (shipp_shift, first page only).
     *
     * @param mixed $pagehead  Result of the core _pagehead()
     * @param float $marginTop Top margin of the template
     * @param float $gap       Space between the address and the table (mm); more on invoices,
     *                         whose QR code starts 5 mm above the table
     * @return mixed
     */
    public function makeRoomForAddress($pagehead, $marginTop, $gap = 3)
    {
        if (!is_array($pagehead) || !isset($pagehead['top_shift'], $pagehead['shipp_shift']) || $this->addressBottom <= 0) {
            return $pagehead;
        }
        // Core: the table of the first page starts at top margin + 80 mm + both shifts
        $over = $this->addressBottom + $gap - ($marginTop + 80 + $pagehead['top_shift'] + $pagehead['shipp_shift']);
        if ($over > 0) {
            $pagehead['shipp_shift'] += $over;
        }
        return $pagehead;
    }

    /**
     * TCPDF::RoundedRect, without the frame around the recipient address
     *
     * @return mixed
     */
    public function RoundedRect(...$args)
    {
        $recipientFrame = $this->afterRecipientLabel && ($args[6] ?? '') === 'D';
        $this->afterRecipientLabel = false;
        if ($recipientFrame) {
            // Core: the recipient name follows right after the frame
            $this->recipientNameNext = true;
            return null;
        }
        return $this->pdf->RoundedRect(...$args);
    }

    /**
     * TCPDF::MultiCell, with the bold line of an address in bold, the heading "Auftraggeber" above
     * the recipient name and without "Von"/"An"
     *
     * @return mixed
     */
    public function MultiCell($w, $h, $txt, $border = 0, $align = 'J', $fill = false, $ln = 1, $x = '', $y = '', $reseth = true, $stretch = 0, $ishtml = false, $autopadding = true, $maxh = 0, $valign = 'T', $fitcell = false)
    {
        $this->afterRecipientLabel = ($this->recipientLabel !== '' && $txt === $this->recipientLabel);
        if ($this->watchText !== '' && $this->watchedY === null && $txt === $this->watchText) {
            $this->watchedY = (float) $this->pdf->GetY();
        }
        if (!empty($this->dropLabels) && in_array($txt, $this->dropLabels, true)) {
            return 1;
        }
        $isName = $this->recipientNameNext;
        $isInfo = $this->recipientInfoNext;
        $this->recipientNameNext = $this->recipientInfoNext = false;
        if ($isName && $this->clientHeading !== '' && !$ishtml && empty($border) && !$fill && $ln == 1 && $x === '' && $y === '') {
            // Bold heading, then the name in normal text, both in the size of the address below
            $left = $this->pdf->GetX();
            $family = $this->pdf->getFontFamily();
            $style = $this->pdf->getFontStyle();
            $size = $this->pdf->getFontSizePt();
            $this->pdf->SetFont($family, 'B', $size - 1);
            $this->pdf->MultiCell($w, 4, $this->clientHeading, 0, $align);
            $this->pdf->SetFont($family, '', $size - 1);
            $this->pdf->SetX($left);
            $this->pdf->MultiCell($w, 4, $txt, 0, $align);
            $this->pdf->SetFont($family, $style, $size);
            $this->recipientInfoNext = true;
            return 1;
        }
        if ($this->boldLine !== '' && !$ishtml && empty($border) && !$fill && $ln == 1 && $x === '' && $y === '' && empty($maxh)
            && strpos("\n".$txt."\n", "\n".$this->boldLine."\n") !== false) {
            self::multiCellBoldLine($this->pdf, $w, $h, $txt, $this->boldLine, $align);
            $this->addressBottom = max($this->addressBottom, (float) $this->pdf->GetY());
            return 1;
        }
        $result = $this->pdf->MultiCell($w, $h, $txt, $border, $align, $fill, $ln, $x, $y, $reseth, $stretch, $ishtml, $autopadding, $maxh, $valign, $fitcell);
        if ($isInfo) {
            // Address without Objektadresse: one line longer than in the core because of the heading
            $this->addressBottom = max($this->addressBottom, (float) $this->pdf->GetY());
        }
        return $result;
    }

    /**
     * Multi-line text at the current position, one of its lines in bold (e.g. "Objektadresse:")
     *
     * @param TCPDF  $pdf      PDF
     * @param float  $w        Width
     * @param float  $h        Minimum line height
     * @param string $txt      Text, lines separated by \n
     * @param string $boldLine Line to print bold
     * @param string $align    Alignment
     * @return void
     */
    public static function multiCellBoldLine($pdf, $w, $h, $txt, $boldLine, $align = 'L')
    {
        $x = $pdf->GetX();
        $family = $pdf->getFontFamily();
        $style = $pdf->getFontStyle();
        $size = $pdf->getFontSizePt();
        $buffer = array();
        $flush = function () use (&$buffer, $pdf, $w, $h, $align, $x) {
            // Empty lines at the end of a part become space, like in one MultiCell
            $blank = 0;
            while (!empty($buffer) && trim(end($buffer)) === '') {
                array_pop($buffer);
                $blank++;
            }
            if (!empty($buffer)) {
                $pdf->SetX($x);
                $pdf->MultiCell($w, $h, implode("\n", $buffer), 0, $align);
            }
            if ($blank) {
                $pdf->SetY($pdf->GetY() + $blank * $pdf->getStringHeight($w, 'X'));
            }
            $buffer = array();
        };
        foreach (explode("\n", (string) $txt) as $line) {
            if (trim($line) !== $boldLine) {
                $buffer[] = $line;
                continue;
            }
            $flush();
            $pdf->SetFont($family, strpos($style, 'B') === false ? $style.'B' : $style, $size);
            $pdf->SetX($x);
            $pdf->MultiCell($w, $h, $line, 0, $align);
            $pdf->SetFont($family, $style, $size);
        }
        $flush();
    }

    /**
     * TCPDF::SetTextColor with dark blue replaced by black (if wanted)
     *
     * @return mixed
     */
    public function SetTextColor($col1 = 0, $col2 = -1, $col3 = -1, $col4 = -1, $ret = false, $name = '')
    {
        if ($this->blackText && !is_array($col1) && (int) $col1 === 0 && (int) $col2 === 0 && (int) $col3 === 60 && (int) $col4 === -1) {
            $col3 = 0;
        }
        return $this->pdf->SetTextColor($col1, $col2, $col3, $col4, $ret, $name);
    }

    /**
     * Every other method of the real PDF
     *
     * @param string $method Method
     * @param array  $args   Arguments
     * @return mixed
     */
    public function __call($method, $args)
    {
        return $this->pdf->$method(...$args);
    }

    /**
     * @param string $name Property
     * @return mixed
     */
    public function __get($name)
    {
        return $this->pdf->$name;
    }

    /**
     * @param string $name  Property
     * @param mixed  $value Value
     * @return void
     */
    public function __set($name, $value)
    {
        $this->pdf->$name = $value;
    }

    /**
     * @param string $name Property
     * @return bool
     */
    public function __isset($name)
    {
        return isset($this->pdf->$name);
    }
}

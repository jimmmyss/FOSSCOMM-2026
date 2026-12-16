<?php
/**
 * QR Code Generator using Endroid/QR-Code with fallback to SVG
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\SvgWriter;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Color\Color;

class QrService {
    /**
     * Generate PNG Binary for QR Code
     */
    public static function generatePng(string $data, int $size = 350): string {
        $qrCode = QrCode::create($data)
            ->setEncoding(new Encoding('UTF-8'))
            ->setErrorCorrectionLevel(ErrorCorrectionLevel::High)
            ->setSize($size)
            ->setMargin(10)
            ->setForegroundColor(new Color(0, 51, 255)) // FOSSCOMM #0033FF Blue
            ->setBackgroundColor(new Color(255, 255, 255));

        $writer = new PngWriter();
        $result = $writer->write($qrCode);
        return $result->getString();
    }

    /**
     * Generate Data URI for embedding directly in <img> tags
     */
    public static function generateDataUri(string $data, int $size = 350): string {
        $png = self::generatePng($data, $size);
        return 'data:image/png;base64,' . base64_encode($png);
    }

    /**
     * Generate SVG markup
     */
    public static function generateSvg(string $data, int $size = 350): string {
        $qrCode = QrCode::create($data)
            ->setEncoding(new Encoding('UTF-8'))
            ->setErrorCorrectionLevel(ErrorCorrectionLevel::High)
            ->setSize($size)
            ->setMargin(10)
            ->setForegroundColor(new Color(0, 51, 255))
            ->setBackgroundColor(new Color(255, 255, 255));

        $writer = new SvgWriter();
        $result = $writer->write($qrCode);
        return $result->getString();
    }
}

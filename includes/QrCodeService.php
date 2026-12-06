<?php
declare(strict_types=1);

/**
 * QrCodeService - Generador nativo de Códigos QR (ISO/IEC 18004, Modo Byte, Nivel M)
 * en PHP puro sin dependencias externas ni llamadas a APIs de terceros.
 *
 * Soporta Versiones 1 a 10 (hasta 213 bytes), corrección de errores Reed-Solomon GF(256),
 * evaluación óptima de las 8 máscaras y salida SVG vectorial / Data URI.
 */
final class QrCodeService
{
    /**
     * Tabla oficial ISO/IEC 18004 Nivel M (Versiones 1..10):
     * [maxBytes, totalDataCodewords, ecPerBlock, [[blockCount, dataPerBlock], ...]]
     */
    private const VERSION_SPEC_M = [
        1  => [14,  16,  10, [[1, 16]]],
        2  => [26,  28,  16, [[1, 28]]],
        3  => [42,  44,  26, [[1, 44]]],
        4  => [62,  64,  18, [[2, 32]]],
        5  => [84,  86,  24, [[2, 43]]],
        6  => [106, 108, 16, [[4, 27]]],
        7  => [122, 124, 18, [[4, 31]]],
        8  => [152, 154, 22, [[2, 38], [2, 39]]],
        9  => [180, 182, 22, [[3, 36], [2, 37]]],
        10 => [213, 216, 26, [[4, 43], [1, 44]]],
    ];

    /** Coordenadas de patrones de alineación por versión (ISO 18004 Anexo E). */
    private const ALIGNMENT_COORDS = [
        1  => [],
        2  => [6, 18],
        3  => [6, 22],
        4  => [6, 26],
        5  => [6, 30],
        6  => [6, 34],
        7  => [6, 22, 38],
        8  => [6, 24, 42],
        9  => [6, 26, 46],
        10 => [6, 28, 50],
    ];

    /**
     * Genera la matriz booleana NxN del Código QR (true = módulo oscuro, false = módulo claro).
     *
     * @return array<int, array<int, bool>>
     */
    public static function encodeMatrix(string $text): array
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        $len = count($bytes);

        if ($len === 0) {
            throw new InvalidArgumentException('El contenido del código QR no puede estar vacío.');
        }

        $version = self::pickVersion($len);
        $spec = self::VERSION_SPEC_M[$version];
        $size = 17 + (4 * $version);

        $dataCodewords = self::encodeDataCodewords($bytes, $version, $spec[1]);
        $finalCodewords = self::buildInterleavedCodewords($dataCodewords, $spec[2], $spec[3]);

        // Inicializar matriz y mapa de módulos reservados (patrones funcionales)
        $base = array_fill(0, $size, array_fill(0, $size, false));
        $isFunc = array_fill(0, $size, array_fill(0, $size, false));

        self::placeFunctionPatterns($base, $isFunc, $version, $size);
        self::placeCodewords($base, $isFunc, $finalCodewords, $size);

        // Evaluar las 8 máscaras estándar y elegir la de menor penalización ISO
        $bestMask = 0;
        $bestPenalty = PHP_INT_MAX;
        $bestMatrix = $base;

        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = self::applyMask($base, $isFunc, $mask, $size);
            self::placeFormatBits($candidate, $mask, $size);
            $penalty = self::calculatePenalty($candidate, $size);

            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $bestMask = $mask;
                $bestMatrix = $candidate;
            }
        }

        self::placeFormatBits($bestMatrix, $bestMask, $size);

        return $bestMatrix;
    }

    /**
     * Renderiza el Código QR como SVG limpio con zona tranquila blanca garantizada.
     */
    public static function renderSvg(
        string $text,
        int $pixelSize = 240,
        int $quietZone = 4,
        string $darkColor = '#0f172a',
        string $lightColor = '#ffffff'
    ): string {
        $matrix = self::encodeMatrix($text);
        $modules = count($matrix);
        $quiet = max(2, min(8, $quietZone));
        $viewSize = $modules + ($quiet * 2);
        $pixelSize = max(96, min(1024, $pixelSize));

        $paths = [];
        for ($r = 0; $r < $modules; $r++) {
            $row = $matrix[$r];
            $c = 0;
            while ($c < $modules) {
                if (!$row[$c]) {
                    $c++;
                    continue;
                }
                $start = $c;
                while ($c < $modules && $row[$c]) {
                    $c++;
                }
                $runLen = $c - $start;
                $x = $start + $quiet;
                $y = $r + $quiet;
                $paths[] = "M{$x},{$y}h{$runLen}v1h-{$runLen}z";
            }
        }

        $safeDark = preg_match('/^#[0-9a-fA-F]{6}$/', $darkColor) === 1 ? $darkColor : '#0f172a';
        $safeLight = preg_match('/^#[0-9a-fA-F]{6}$/', $lightColor) === 1 ? $lightColor : '#ffffff';
        $pathData = implode('', $paths);

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $viewSize . ' ' . $viewSize . '" '
            . 'width="' . $pixelSize . '" height="' . $pixelSize . '" '
            . 'shape-rendering="crispEdges" role="img" aria-label="Código QR de acceso a UBV Lab">'
            . '<rect width="' . $viewSize . '" height="' . $viewSize . '" fill="' . $safeLight . '"/>'
            . '<path d="' . $pathData . '" fill="' . $safeDark . '"/>'
            . '</svg>';
    }

    /**
     * Retorna el SVG codificado en Base64 como Data URI listo para <img> o descarga PNG vía Canvas.
     */
    public static function renderDataUri(string $text, int $pixelSize = 240, int $quietZone = 4): string
    {
        return 'data:image/svg+xml;base64,' . base64_encode(self::renderSvg($text, $pixelSize, $quietZone));
    }

    private static function pickVersion(int $byteLength): int
    {
        foreach (self::VERSION_SPEC_M as $version => $spec) {
            if ($byteLength <= $spec[0]) {
                return $version;
            }
        }

        throw new InvalidArgumentException('La URL supera el límite máximo soportado por el código QR (213 caracteres).');
    }

    /**
     * Codifica el flujo de bits en modo Byte (0100) + terminador + padding 0xEC/0x11.
     *
     * @param array<int, int> $bytes
     * @return array<int, int>
     */
    private static function encodeDataCodewords(array $bytes, int $version, int $totalDataCodewords): array
    {
        $bits = [];
        $appendBits = static function (int $value, int $bitLength) use (&$bits): void {
            for ($i = $bitLength - 1; $i >= 0; $i--) {
                $bits[] = ($value >> $i) & 1;
            }
        };

        // Indicador de modo Byte = 0100
        $appendBits(0b0100, 4);

        // Longitud de caracteres: 8 bits para V1-V9, 16 bits para V10+
        $countBits = $version <= 9 ? 8 : 16;
        $appendBits(count($bytes), $countBits);

        foreach ($bytes as $byte) {
            $appendBits($byte, 8);
        }

        $capacityBits = $totalDataCodewords * 8;

        // Terminador de hasta 4 ceros
        $terminatorLen = min(4, $capacityBits - count($bits));
        for ($i = 0; $i < $terminatorLen; $i++) {
            $bits[] = 0;
        }

        // Alinear al siguiente múltiplo de 8
        while ((count($bits) % 8) !== 0) {
            $bits[] = 0;
        }

        $codewords = [];
        $totalBits = count($bits);
        for ($i = 0; $i < $totalBits; $i += 8) {
            $byte = 0;
            for ($j = 0; $j < 8; $j++) {
                $byte = ($byte << 1) | $bits[$i + $j];
            }
            $codewords[] = $byte;
        }

        // Bytes de relleno alternados (0xEC, 0x11)
        $padBytes = [0xEC, 0x11];
        $padIndex = 0;
        while (count($codewords) < $totalDataCodewords) {
            $codewords[] = $padBytes[$padIndex & 1];
            $padIndex++;
        }

        return $codewords;
    }

    /**
     * Divide en bloques, genera bytes Reed-Solomon e intercala según ISO 18004.
     *
     * @param array<int, int> $dataCodewords
     * @param array<int, array{0:int, 1:int}> $blockGroups
     * @return array<int, int>
     */
    private static function buildInterleavedCodewords(array $dataCodewords, int $ecPerBlock, array $blockGroups): array
    {
        $generator = self::rsGeneratorPoly($ecPerBlock);
        $dataBlocks = [];
        $ecBlocks = [];
        $offset = 0;
        $maxDataLen = 0;

        foreach ($blockGroups as [$count, $dataLen]) {
            for ($b = 0; $b < $count; $b++) {
                $chunk = array_slice($dataCodewords, $offset, $dataLen);
                $offset += $dataLen;
                $dataBlocks[] = $chunk;
                $ecBlocks[] = self::rsComputeRemainder($chunk, $generator);
                if ($dataLen > $maxDataLen) {
                    $maxDataLen = $dataLen;
                }
            }
        }

        $result = [];
        $numBlocks = count($dataBlocks);

        for ($i = 0; $i < $maxDataLen; $i++) {
            for ($b = 0; $b < $numBlocks; $b++) {
                if ($i < count($dataBlocks[$b])) {
                    $result[] = $dataBlocks[$b][$i];
                }
            }
        }

        for ($i = 0; $i < $ecPerBlock; $i++) {
            for ($b = 0; $b < $numBlocks; $b++) {
                $result[] = $ecBlocks[$b][$i];
            }
        }

        return $result;
    }

    /**
     * Multiplicación en el campo finito GF(256) con polinomio primitivo 0x11D.
     */
    private static function gfMul(int $a, int $b): int
    {
        $res = 0;
        for ($i = 7; $i >= 0; $i--) {
            $res = ($res << 1) ^ (($res >> 7) * 0x11D);
            if ((($b >> $i) & 1) !== 0) {
                $res ^= $a;
            }
        }

        return $res & 0xFF;
    }

    /**
     * Construye el polinomio generador Reed-Solomon de grado $degree (coeficientes sin el término líder 1).
     *
     * @return array<int, int>
     */
    private static function rsGeneratorPoly(int $degree): array
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;

        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = self::gfMul($result[$j], $root);
                if ($j + 1 < $degree) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
            $root = self::gfMul($root, 0x02);
        }

        return $result;
    }

    /**
     * Calcula los bytes de paridad Reed-Solomon para un bloque de datos.
     *
     * @param array<int, int> $data
     * @param array<int, int> $generator
     * @return array<int, int>
     */
    private static function rsComputeRemainder(array $data, array $generator): array
    {
        $degree = count($generator);
        $result = array_fill(0, $degree, 0);

        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($result);
            $result[] = 0;
            for ($i = 0; $i < $degree; $i++) {
                $result[$i] ^= self::gfMul($generator[$i], $factor);
            }
        }

        return $result;
    }

    private static function placeFunctionPatterns(array &$matrix, array &$isFunc, int $version, int $size): void
    {
        // Patrones de temporización (fila 6 y columna 6)
        for ($i = 0; $i < $size; $i++) {
            $dark = ($i % 2) === 0;
            $matrix[6][$i] = $dark;
            $isFunc[6][$i] = true;
            $matrix[$i][6] = $dark;
            $isFunc[$i][6] = true;
        }

        // 3 patrones de búsqueda (7x7) + separadores blancos de 1 módulo
        self::placeFinder($matrix, $isFunc, 0, 0, $size);
        self::placeFinder($matrix, $isFunc, 0, $size - 7, $size);
        self::placeFinder($matrix, $isFunc, $size - 7, 0, $size);

        // Patrones de alineación (5x5) para Versiones >= 2
        $coords = self::ALIGNMENT_COORDS[$version] ?? [];
        $coordCount = count($coords);
        for ($i = 0; $i < $coordCount; $i++) {
            for ($j = 0; $j < $coordCount; $j++) {
                $r = $coords[$i];
                $c = $coords[$j];
                // Omitir las 3 esquinas ocupadas por los patrones de búsqueda
                if (($i === 0 && $j === 0)
                    || ($i === 0 && $j === $coordCount - 1)
                    || ($i === $coordCount - 1 && $j === 0)) {
                    continue;
                }
                self::placeAlignment($matrix, $isFunc, $r, $c);
            }
        }

        // Reservar áreas de información de formato (se llenan luego de aplicar máscara)
        for ($i = 0; $i <= 8; $i++) {
            $isFunc[8][$i] = true;
            $isFunc[$i][8] = true;
        }
        for ($i = $size - 8; $i < $size; $i++) {
            $isFunc[8][$i] = true;
            $isFunc[$i][8] = true;
        }

        // Módulo oscuro fijo (4*V + 9, 8)
        $matrix[$size - 8][8] = true;
        $isFunc[$size - 8][8] = true;

        // Información de versión (18 bits Golay BCH) para Versiones >= 7
        if ($version >= 7) {
            $rem = $version;
            for ($i = 0; $i < 12; $i++) {
                $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
            }
            $bits = ($version << 12) | $rem;

            for ($i = 0; $i < 18; $i++) {
                $dark = (($bits >> $i) & 1) !== 0;
                $a = $size - 11 + ($i % 3);
                $b = intdiv($i, 3);
                $matrix[$a][$b] = $dark;
                $isFunc[$a][$b] = true;
                $matrix[$b][$a] = $dark;
                $isFunc[$b][$a] = true;
            }
        }
    }

    private static function placeFinder(array &$matrix, array &$isFunc, int $top, int $left, int $size): void
    {
        for ($dr = -1; $dr <= 7; $dr++) {
            for ($dc = -1; $dc <= 7; $dc++) {
                $r = $top + $dr;
                $c = $left + $dc;
                if ($r < 0 || $r >= $size || $c < 0 || $c >= $size) {
                    continue;
                }
                $dist = max(abs($dr - 3), abs($dc - 3));
                $matrix[$r][$c] = ($dist !== 2 && $dist !== 4);
                $isFunc[$r][$c] = true;
            }
        }
    }

    private static function placeAlignment(array &$matrix, array &$isFunc, int $centerR, int $centerC): void
    {
        for ($dr = -2; $dr <= 2; $dr++) {
            for ($dc = -2; $dc <= 2; $dc++) {
                $dist = max(abs($dr), abs($dc));
                $matrix[$centerR + $dr][$centerC + $dc] = ($dist !== 1);
                $isFunc[$centerR + $dr][$centerC + $dc] = true;
            }
        }
    }

    private static function placeCodewords(array &$matrix, array $isFunc, array $codewords, int $size): void
    {
        $bitIndex = 0;
        $totalBits = count($codewords) * 8;
        $upward = true;

        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $size; $vert++) {
                $r = $upward ? ($size - 1 - $vert) : $vert;
                for ($j = 0; $j < 2; $j++) {
                    $c = $right - $j;
                    if ($isFunc[$r][$c]) {
                        continue;
                    }
                    $dark = false;
                    if ($bitIndex < $totalBits) {
                        $dark = (($codewords[$bitIndex >> 3] >> (7 - ($bitIndex & 7))) & 1) !== 0;
                        $bitIndex++;
                    }
                    $matrix[$r][$c] = $dark;
                }
            }
            $upward = !$upward;
        }
    }

    private static function applyMask(array $base, array $isFunc, int $mask, int $size): array
    {
        $out = $base;
        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c < $size; $c++) {
                if ($isFunc[$r][$c]) {
                    continue;
                }
                $invert = match ($mask) {
                    0 => (($r + $c) % 2) === 0,
                    1 => ($r % 2) === 0,
                    2 => ($c % 3) === 0,
                    3 => (($r + $c) % 3) === 0,
                    4 => ((intdiv($r, 2) + intdiv($c, 3)) % 2) === 0,
                    5 => ((($r * $c) % 2) + (($r * $c) % 3)) === 0,
                    6 => (((($r * $c) % 2) + (($r * $c) % 3)) % 2) === 0,
                    7 => (((($r + $c) % 2) + (($r * $c) % 3)) % 2) === 0,
                    default => false,
                };
                if ($invert) {
                    $out[$r][$c] = !$out[$r][$c];
                }
            }
        }

        return $out;
    }

    /**
     * Inserta los 15 bits de información de formato (Nivel M = 00, BCH 0x537, máscara 0x5412).
     */
    private static function placeFormatBits(array &$matrix, int $mask, int $size): void
    {
        $ecIndicatorM = 0b00;
        $data = ($ecIndicatorM << 3) | ($mask & 0x07);
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;

        // Copia 1: alrededor del patrón de búsqueda superior izquierdo
        $topLeftCols = [0, 1, 2, 3, 4, 5, 7, 8];
        for ($i = 0; $i < 8; $i++) {
            $matrix[8][$topLeftCols[$i]] = (($bits >> (14 - $i)) & 1) !== 0;
        }
        $topLeftRows = [7, 5, 4, 3, 2, 1, 0];
        for ($i = 0; $i < 7; $i++) {
            $matrix[$topLeftRows[$i]][8] = (($bits >> (6 - $i)) & 1) !== 0;
        }

        // Copia 2: borde inferior izquierdo y superior derecho
        for ($i = 0; $i < 7; $i++) {
            $matrix[$size - 1 - $i][8] = (($bits >> (14 - $i)) & 1) !== 0;
        }
        for ($i = 0; $i < 8; $i++) {
            $matrix[8][$size - 8 + $i] = (($bits >> (7 - $i)) & 1) !== 0;
        }

        // Módulo oscuro fijo
        $matrix[$size - 8][8] = true;
    }

    /**
     * Reglas oficiales de penalización ISO/IEC 18004 (N1, N2, N3, N4).
     */
    private static function calculatePenalty(array $matrix, int $size): int
    {
        $penalty = 0;

        // N1: 5 o más módulos consecutivos del mismo color en filas y columnas
        for ($r = 0; $r < $size; $r++) {
            $runColor = $matrix[$r][0];
            $runLen = 1;
            for ($c = 1; $c < $size; $c++) {
                if ($matrix[$r][$c] === $runColor) {
                    $runLen++;
                } else {
                    if ($runLen >= 5) {
                        $penalty += 3 + ($runLen - 5);
                    }
                    $runColor = $matrix[$r][$c];
                    $runLen = 1;
                }
            }
            if ($runLen >= 5) {
                $penalty += 3 + ($runLen - 5);
            }
        }

        for ($c = 0; $c < $size; $c++) {
            $runColor = $matrix[0][$c];
            $runLen = 1;
            for ($r = 1; $r < $size; $r++) {
                if ($matrix[$r][$c] === $runColor) {
                    $runLen++;
                } else {
                    if ($runLen >= 5) {
                        $penalty += 3 + ($runLen - 5);
                    }
                    $runColor = $matrix[$r][$c];
                    $runLen = 1;
                }
            }
            if ($runLen >= 5) {
                $penalty += 3 + ($runLen - 5);
            }
        }

        // N2: bloques 2x2 del mismo color
        for ($r = 0; $r < $size - 1; $r++) {
            for ($c = 0; $c < $size - 1; $c++) {
                $v = $matrix[$r][$c];
                if ($v === $matrix[$r][$c + 1] && $v === $matrix[$r + 1][$c] && $v === $matrix[$r + 1][$c + 1]) {
                    $penalty += 3;
                }
            }
        }

        // N3: secuencias tipo finder (1:1:3:1:1 con 4 blancos antes o después)
        $patA = [true, false, true, true, true, false, true, false, false, false, false];
        $patB = [false, false, false, false, true, false, true, true, true, false, true];
        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c <= $size - 11; $c++) {
                $matchA = true;
                $matchB = true;
                for ($k = 0; $k < 11; $k++) {
                    if ($matrix[$r][$c + $k] !== $patA[$k]) {
                        $matchA = false;
                    }
                    if ($matrix[$r][$c + $k] !== $patB[$k]) {
                        $matchB = false;
                    }
                    if (!$matchA && !$matchB) {
                        break;
                    }
                }
                if ($matchA || $matchB) {
                    $penalty += 40;
                }
            }
        }
        for ($c = 0; $c < $size; $c++) {
            for ($r = 0; $r <= $size - 11; $r++) {
                $matchA = true;
                $matchB = true;
                for ($k = 0; $k < 11; $k++) {
                    if ($matrix[$r + $k][$c] !== $patA[$k]) {
                        $matchA = false;
                    }
                    if ($matrix[$r + $k][$c] !== $patB[$k]) {
                        $matchB = false;
                    }
                    if (!$matchA && !$matchB) {
                        break;
                    }
                }
                if ($matchA || $matchB) {
                    $penalty += 40;
                }
            }
        }

        // N4: balance de módulos oscuros respecto al 50%
        $darkCount = 0;
        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c < $size; $c++) {
                if ($matrix[$r][$c]) {
                    $darkCount++;
                }
            }
        }
        $total = $size * $size;
        $k = (int) floor(abs(($darkCount * 20) - ($total * 10)) / $total);
        $penalty += $k * 10;

        return $penalty;
    }
}

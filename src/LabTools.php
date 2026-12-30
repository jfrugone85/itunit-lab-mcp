<?php

namespace ItUnit\Mcp;

use DateTimeImmutable;
use DateTimeZone;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Exception\ToolCallException;

/**
 * Herramientas deterministas del Laboratorio de IT Unit.
 *
 * Las herramientas no usan red, no guardan datos y no dependen de un LLM.
 * Las cifras de salud, crédito y precios son referenciales.
 */
class LabTools
{
    private const NOTE = 'Resultado referencial; no constituye asesoría profesional.';

    private function fail(string $message): never
    {
        throw new ToolCallException($message);
    }

    private function round(float $value, int $precision = 2): float
    {
        return round($value, $precision);
    }

    private function checkNonNegative(float $value, string $field): void
    {
        if (!is_finite($value) || $value < 0) {
            $this->fail("El campo {$field} debe ser un número mayor o igual a cero.");
        }
    }

    private function checkPositive(float $value, string $field): void
    {
        if (!is_finite($value) || $value <= 0) {
            $this->fail("El campo {$field} debe ser un número mayor que cero.");
        }
    }

    #[McpTool(
        name: 'calcular_iva',
        description: 'Calcula el IVA chileno (19% por defecto) o separa el IVA de un monto bruto. Parámetros: monto, modo (agregar|quitar), tasa opcional 0-100.'
    )]
    public function calcularIva(float $monto, string $modo = 'agregar', float $tasa = 19.0): array
    {
        $this->checkPositive($monto, 'monto');
        if ($tasa < 0 || $tasa > 100) {
            $this->fail('La tasa debe estar entre 0 y 100.');
        }
        if (!in_array($modo, ['agregar', 'quitar'], true)) {
            $this->fail('El modo debe ser "agregar" o "quitar".');
        }

        if ($modo === 'agregar') {
            $neto = $monto;
            $iva = $monto * $tasa / 100;
            $bruto = $monto + $iva;
        } else {
            $bruto = $monto;
            $neto = $monto / (1 + $tasa / 100);
            $iva = $bruto - $neto;
        }

        return [
            'modo' => $modo,
            'tasa_porcentaje' => $tasa,
            'neto' => $this->round($neto),
            'iva' => $this->round($iva),
            'bruto' => $this->round($bruto),
            'nota' => 'Aplica la tasa general indicada; existen bienes y servicios con tratamiento especial. '.self::NOTE,
        ];
    }

    #[McpTool(
        name: 'porcentaje_de',
        description: 'Calcula qué porcentaje de un número corresponde a un valor. Ejemplo: 19% de 100.000.'
    )]
    public function porcentajeDe(float $porcentaje, float $numero): array
    {
        $this->checkNonNegative($porcentaje, 'porcentaje');
        return [
            'porcentaje' => $porcentaje,
            'numero' => $numero,
            'resultado' => $this->round($numero * $porcentaje / 100),
            'formula' => 'porcentaje × número ÷ 100',
            'nota' => self::NOTE,
        ];
    }

    #[McpTool(
        name: 'que_porcentaje_es',
        description: 'Calcula qué porcentaje representa una parte respecto de un total.'
    )]
    public function quePorcentajeEs(float $parte, float $total): array
    {
        $this->checkPositive($total, 'total');
        return [
            'parte' => $parte,
            'total' => $total,
            'porcentaje' => $this->round($parte / $total * 100),
            'formula' => 'parte ÷ total × 100',
            'nota' => self::NOTE,
        ];
    }

    #[McpTool(
        name: 'variacion_porcentual',
        description: 'Calcula la variación porcentual entre un valor inicial y uno final. positiva subida, negativa bajada.'
    )]
    public function variacionPorcentual(float $inicial, float $final): array
    {
        if ($inicial == 0.0) {
            $this->fail('El valor inicial no puede ser cero.');
        }
        return [
            'inicial' => $inicial,
            'final' => $final,
            'variacion_porcentaje' => $this->round(($final - $inicial) / $inicial * 100),
            'formula' => '(final − inicial) ÷ inicial × 100',
            'nota' => self::NOTE,
        ];
    }

    #[McpTool(
        name: 'regla_de_tres',
        description: 'Resuelve la proporción A es a B como C es a X. Recibe a, b y c; devuelve x = b × c ÷ a.'
    )]
    public function reglaDeTres(float $a, float $b, float $c): array
    {
        if ($a == 0.0) {
            $this->fail('El valor A no puede ser cero.');
        }
        return [
            'a' => $a,
            'b' => $b,
            'c' => $c,
            'x' => $this->round($b * $c / $a),
            'formula' => 'x = b × c ÷ a',
        ];
    }

    #[McpTool(
        name: 'promedio_notas',
        description: 'Calcula el promedio ponderado de notas en escala chilena 1 a 7. Recibe notas y ponderaciones opcionales (pesos relativos).'
    )]
    public function promedioNotas(array $notas, ?array $ponderaciones = null): array
    {
        if ($notas === []) {
            $this->fail('Debes enviar al menos una nota.');
        }
        $notas = array_values($notas);
        $weights = $ponderaciones === null ? array_fill(0, count($notas), 1.0) : array_values($ponderaciones);
        if (count($weights) !== count($notas)) {
            $this->fail('La cantidad de ponderaciones debe coincidir con la de notas.');
        }
        $sum = 0.0;
        $weightSum = 0.0;
        foreach ($notas as $i => $nota) {
            if (!is_numeric($nota) || $nota < 1 || $nota > 7) {
                $this->fail('Cada nota debe estar entre 1 y 7.');
            }
            $weight = (float) $weights[$i];
            if (!is_finite($weight) || $weight < 0) {
                $this->fail('Las ponderaciones deben ser números no negativos.');
            }
            $sum += (float) $nota * $weight;
            $weightSum += $weight;
        }
        if ($weightSum <= 0) {
            $this->fail('La suma de ponderaciones debe ser mayor que cero.');
        }
        $promedio = $sum / $weightSum;
        return [
            'promedio' => $this->round($promedio, 2),
            'aprueba' => $promedio >= 4.0,
            'nota_minima_aprobacion' => 4.0,
            'nota_maxima' => 7.0,
            'nota' => self::NOTE,
        ];
    }

    #[McpTool(
        name: 'calcular_imc',
        description: 'Calcula el índice de masa corporal (IMC) con peso en kg y altura en metros.'
    )]
    public function calcularImc(float $peso_kg, float $altura_m): array
    {
        $this->checkPositive($peso_kg, 'peso_kg');
        $this->checkPositive($altura_m, 'altura_m');
        if ($altura_m < 0.5 || $altura_m > 2.5) {
            $this->fail('La altura debe estar entre 0,5 y 2,5 metros.');
        }
        $imc = $peso_kg / ($altura_m ** 2);
        $category = match (true) {
            $imc < 18.5 => 'Bajo peso',
            $imc < 25.0 => 'Rango normal',
            $imc < 30.0 => 'Sobrepeso',
            default => 'Obesidad',
        };
        return [
            'imc' => $this->round($imc, 1),
            'categoria' => $category,
            'peso_kg' => $peso_kg,
            'altura_m' => $altura_m,
            'nota' => 'El IMC es una referencia poblacional; no distingue masa muscular ni condición clínica. '.self::NOTE,
        ];
    }

    #[McpTool(
        name: 'calcular_calorias',
        description: 'Estima la tasa metabólica basal y el gasto de mantenimiento con Mifflin-St Jeor. sexo: hombre|mujer; factor_actividad: 1.2, 1.375, 1.55, 1.725 o 1.9.'
    )]
    public function calcularCalorias(float $peso_kg, float $altura_cm, int $edad, string $sexo, float $factor_actividad = 1.375): array
    {
        $this->checkPositive($peso_kg, 'peso_kg');
        $this->checkPositive($altura_cm, 'altura_cm');
        if ($edad < 14 || $edad > 100) {
            $this->fail('La edad debe estar entre 14 y 100 años.');
        }
        if ($peso_kg < 30 || $peso_kg > 300) {
            $this->fail('El peso debe estar entre 30 y 300 kg.');
        }
        if ($altura_cm < 100 || $altura_cm > 250) {
            $this->fail('La estatura debe estar entre 100 y 250 cm.');
        }
        $sexo = strtolower($sexo);
        if (!in_array($sexo, ['hombre', 'mujer'], true)) {
            $this->fail('El sexo debe ser "hombre" o "mujer".');
        }
        $factors = [1.2, 1.375, 1.55, 1.725, 1.9];
        if (!in_array($factor_actividad, $factors, true)) {
            $this->fail('El factor de actividad debe ser 1.2, 1.375, 1.55, 1.725 o 1.9.');
        }
        $bmr = 10 * $peso_kg + 6.25 * $altura_cm - 5 * $edad + ($sexo === 'hombre' ? 5 : -161);
        $maintenance = $bmr * $factor_actividad;
        return [
            'tmb_kcal' => round($bmr),
            'mantenimiento_kcal' => round($maintenance),
            'bajar_10_20_porciento' => [round($maintenance * 0.8), round($maintenance * 0.9)],
            'subir_10_20_porciento' => [round($maintenance * 1.1), round($maintenance * 1.2)],
            'nota' => 'Estimación poblacional; no sirve para menores, embarazo ni decisiones médicas. '.self::NOTE,
        ];
    }

    #[McpTool(
        name: 'calcular_ritmo',
        description: 'Calcula ritmo (min/km), velocidad (km/h) y tiempos a 5K, 10K, 21K y 42K a partir de distancia en km y tiempo en horas, minutos y segundos.'
    )]
    public function calcularRitmo(float $distancia_km, int $horas = 0, int $minutos = 0, int $segundos = 0): array
    {
        $this->checkPositive($distancia_km, 'distancia_km');
        if ($horas < 0 || $minutos < 0 || $segundos < 0) {
            $this->fail('El tiempo no puede ser negativo.');
        }
        $total = $horas * 3600 + $minutos * 60 + $segundos;
        if ($total <= 0) {
            $this->fail('El tiempo total debe ser mayor que cero.');
        }
        $pace = $total / $distancia_km;
        $format = static function (float $seconds): string {
            $seconds = (int) round($seconds);
            return sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
        };
        $splits = [];
        foreach ([5, 10, 21, 42] as $km) {
            $splits["{$km}K"] = $format($pace * $km);
        }
        return [
            'ritmo_min_km' => $format($pace),
            'ritmo_segundos_por_km' => $this->round($pace, 2),
            'velocidad_km_h' => $this->round($distancia_km / ($total / 3600)),
            'tiempos_estimados' => $splits,
            'nota' => 'Los tiempos son proyecciones al mismo ritmo; no consideran fatiga ni terreno.',
        ];
    }

    #[McpTool(
        name: 'calcular_descuento',
        description: 'Calcula el ahorro y el precio final de un descuento porcentual simple.'
    )]
    public function calcularDescuento(float $precio, float $descuento_porcentaje): array
    {
        $this->checkPositive($precio, 'precio');
        if ($descuento_porcentaje < 0 || $descuento_porcentaje > 100) {
            $this->fail('El descuento debe estar entre 0 y 100.');
        }
        $saving = $precio * $descuento_porcentaje / 100;
        return [
            'precio_original' => $precio,
            'descuento_porcentaje' => $descuento_porcentaje,
            'ahorro' => $this->round($saving),
            'precio_final' => $this->round($precio - $saving),
            'nota' => 'Descuentos sucesivos no se suman: se aplican sobre el precio ya rebajado.',
        ];
    }

    #[McpTool(
        name: 'calcular_propina',
        description: 'Calcula la propina y el total a pagar, opcionalmente dividido entre personas.'
    )]
    public function calcularPropina(float $cuenta, float $porcentaje = 10.0, int $personas = 1): array
    {
        $this->checkPositive($cuenta, 'cuenta');
        if ($porcentaje < 0 || $porcentaje > 100) {
            $this->fail('El porcentaje de propina debe estar entre 0 y 100.');
        }
        if ($personas < 1) {
            $this->fail('La cantidad de personas debe ser al menos 1.');
        }
        $tip = $cuenta * $porcentaje / 100;
        $total = $cuenta + $tip;
        return [
            'cuenta' => $cuenta,
            'propina' => $this->round($tip),
            'total' => $this->round($total),
            'por_persona' => $this->round($total / $personas),
            'personas' => $personas,
        ];
    }

    #[McpTool(
        name: 'calcular_horas',
        description: 'Calcula la duración entre dos horas (HH:MM), descuenta colación y calcula pago estimado si se envía valor_hora.'
    )]
    public function calcularHoras(string $hora_inicio, string $hora_fin, int $colacion_min = 0, ?float $valor_hora = null): array
    {
        $parse = static function (string $time): int {
            if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $time, $m)) {
                return -1;
            }
            return (int) $m[1] * 60 + (int) $m[2];
        };
        $start = $parse($hora_inicio);
        $end = $parse($hora_fin);
        if ($start < 0 || $end < 0) {
            $this->fail('Las horas deben tener formato HH:MM.');
        }
        $colacion_min = max(0, $colacion_min);
        $crosses = $end < $start;
        $gross = $end - $start + ($crosses ? 1440 : 0);
        if ($colacion_min > $gross) {
            $this->fail('La colación no puede superar la duración total.');
        }
        $worked = $gross - $colacion_min;
        $decimal = $worked / 60;
        return [
            'duracion_minutos' => $worked,
            'duracion' => sprintf('%d h %d min', intdiv($worked, 60), $worked % 60),
            'horas_decimales' => $this->round($decimal),
            'cruza_medianoche' => $crosses,
            'pago_estimado' => $valor_hora === null ? null : $this->round($decimal * $valor_hora),
            'nota' => 'No aplica recargos legales por horas extra, turnos nocturnos o feriados. '.self::NOTE,
        ];
    }

    #[McpTool(
        name: 'convertir_temperatura',
        description: 'Convierte temperatura entre Celsius (c), Fahrenheit (f) y Kelvin (k).'
    )]
    public function convertirTemperatura(float $valor, string $desde, string $hasta): array
    {
        $from = strtolower($desde);
        $to = strtolower($hasta);
        $valid = ['c', 'f', 'k'];
        if (!in_array($from, $valid, true) || !in_array($to, $valid, true)) {
            $this->fail('Las unidades deben ser c (Celsius), f (Fahrenheit) o k (Kelvin).');
        }
        $celsius = match ($from) {
            'c' => $valor,
            'f' => ($valor - 32) * 5 / 9,
            'k' => $valor - 273.15,
        };
        if ($celsius < -273.15) {
            $this->fail('La temperatura no puede estar por debajo del cero absoluto.');
        }
        $result = match ($to) {
            'c' => $celsius,
            'f' => $celsius * 9 / 5 + 32,
            'k' => $celsius + 273.15,
        };
        return ['valor' => $valor, 'desde' => strtoupper($from), 'hasta' => strtoupper($to), 'resultado' => $this->round($result, 4)];
    }

    #[McpTool(
        name: 'calcular_credito',
        description: 'Simula un crédito con cuota fija (amortización francesa): monto, pie opcional, tasa anual nominal y plazo en años.'
    )]
    public function calcularCredito(float $monto, float $tasa_anual, int $anios, float $pie = 0.0): array
    {
        $this->checkPositive($monto, 'monto');
        $this->checkNonNegative($pie, 'pie');
        if ($pie >= $monto) {
            $this->fail('El pie debe ser menor que el monto.');
        }
        if ($tasa_anual < 0 || $tasa_anual > 200) {
            $this->fail('La tasa anual debe estar entre 0 y 200.');
        }
        if ($anios < 1 || $anios > 50) {
            $this->fail('El plazo debe estar entre 1 y 50 años.');
        }
        $financed = $monto - $pie;
        $months = $anios * 12;
        $i = $tasa_anual / 100 / 12;
        $payment = $i === 0.0 ? $financed / $months : $financed * $i / (1 - (1 + $i) ** -$months);
        $total = $payment * $months;
        return [
            'monto' => $monto,
            'pie' => $pie,
            'monto_financiado' => $this->round($financed),
            'tasa_anual_porcentaje' => $tasa_anual,
            'plazo_anios' => $anios,
            'cuota_mensual' => $this->round($payment),
            'total_pagado' => $this->round($total),
            'intereses_totales' => $this->round($total - $financed),
            'nota' => 'No incluye seguros, comisiones, gastos de estudio ni cambios de tasa. '.self::NOTE,
        ];
    }

    #[McpTool(
        name: 'calcular_interes_compuesto',
        description: 'Simula interés compuesto con capital inicial, aporte mensual, tasa anual y plazo en años, capitalizando mensualmente.'
    )]
    public function calcularInteresCompuesto(float $capital, float $aporte_mensual, float $tasa_anual, int $anios): array
    {
        $this->checkNonNegative($capital, 'capital');
        $this->checkNonNegative($aporte_mensual, 'aporte_mensual');
        if ($tasa_anual <= -100) {
            $this->fail('La tasa anual debe ser mayor que -100.');
        }
        if ($anios < 1 || $anios > 50) {
            $this->fail('El plazo debe estar entre 1 y 50 años.');
        }
        $months = $anios * 12;
        $monthlyRate = (1 + $tasa_anual / 100) ** (1 / 12) - 1;
        $balance = $capital;
        $contributed = $capital;
        for ($m = 1; $m <= $months; $m++) {
            $balance *= 1 + $monthlyRate;
            $balance += $aporte_mensual;
            $contributed += $aporte_mensual;
        }
        return [
            'saldo_final' => $this->round($balance),
            'total_aportado' => $this->round($contributed),
            'interes_generado' => $this->round($balance - $contributed),
            'tasa_anual_porcentaje' => $tasa_anual,
            'plazo_anios' => $anios,
            'nota' => 'Simulación educativa; no asegura rentabilidad ni considera inflación o impuestos.',
        ];
    }

    #[McpTool(
        name: 'calcular_edad',
        description: 'Calcula la edad en años, meses y días entre una fecha de nacimiento (YYYY-MM-DD) y una fecha de referencia opcional.'
    )]
    public function calcularEdad(string $fecha_nacimiento, ?string $fecha_referencia = null): array
    {
        $tz = new DateTimeZone('America/Santiago');
        $birth = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha_nacimiento, $tz);
        $ref = $fecha_referencia === null
            ? new DateTimeImmutable('today', $tz)
            : DateTimeImmutable::createFromFormat('!Y-m-d', $fecha_referencia, $tz);
        if (!$birth || $birth->format('Y-m-d') !== $fecha_nacimiento) {
            $this->fail('La fecha de nacimiento debe tener formato YYYY-MM-DD.');
        }
        if ($fecha_referencia !== null && (!$ref || $ref->format('Y-m-d') !== $fecha_referencia)) {
            $this->fail('La fecha de referencia debe tener formato YYYY-MM-DD.');
        }
        if ($birth > $ref) {
            $this->fail('La fecha de nacimiento no puede ser posterior a la fecha de referencia.');
        }
        $diff = $birth->diff($ref);
        return [
            'anios' => $diff->y,
            'meses' => $diff->m,
            'dias' => $diff->d,
            'dias_totales' => (int) $birth->diff($ref)->format('%a'),
            'fecha_referencia' => $ref->format('Y-m-d'),
        ];
    }

    #[McpTool(
        name: 'calcular_edad_mascota',
        description: 'Convierte la edad de un perro o gato a años humanos aproximados. especie: perro|gato; tamano para perro: pequeno|mediano|grande.'
    )]
    public function calcularEdadMascota(string $especie, float $edad_anios, int $edad_meses = 0, string $tamano = 'mediano'): array
    {
        $species = strtolower($especie);
        $size = strtolower($tamano);
        if (!in_array($species, ['perro', 'gato'], true)) {
            $this->fail('La especie debe ser "perro" o "gato".');
        }
        if ($edad_anios < 0 || $edad_meses < 0) {
            $this->fail('La edad no puede ser negativa.');
        }
        $totalMonths = (int) round($edad_anios * 12) + $edad_meses;
        if ($totalMonths <= 0 || $totalMonths > 360) {
            $this->fail('La edad debe estar entre 1 mes y 30 años.');
        }
        if ($species === 'perro') {
            $steps = ['pequeno' => 4, 'mediano' => 5, 'grande' => 6];
            if (!isset($steps[$size])) {
                $this->fail('El tamaño debe ser pequeno, mediano o grande.');
            }
            $step = $steps[$size];
        } else {
            $step = 4;
        }
        $totalYears = $totalMonths / 12;
        $human = $totalYears < 1
            ? $totalYears * 15
            : ($totalYears < 2 ? 15 + ($totalYears - 1) * 9 : 24 + ($totalYears - 2) * $step);
        $seniorAfter = $species === 'gato' ? 11 : ($size === 'grande' ? 7 : ($size === 'mediano' ? 8 : 9));
        $stage = $totalYears < 1 ? ($species === 'gato' ? 'Gatito' : 'Cachorro')
            : ($totalYears < 3 ? 'Joven' : ($totalYears < $seniorAfter ? 'Adulto' : 'Senior'));
        return [
            'especie' => $species,
            'edad' => sprintf('%d años y %d meses', intdiv($totalMonths, 12), $totalMonths % 12),
            'anios_humanos_aproximados' => $this->round($human, 1),
            'etapa' => $stage,
            'nota' => 'Aproximación por tamaño/especie; la salud y la raza importan. '.self::NOTE,
        ];
    }

    #[McpTool(
        name: 'convertir_romano',
        description: 'Convierte un entero 1-3999 a número romano o un número romano a entero.'
    )]
    public function convertirRomano(string $valor): array
    {
        $valor = strtoupper(trim($valor));
        if ($valor === '') {
            $this->fail('Envía un número o un número romano.');
        }
        if (preg_match('/^\d+$/', $valor)) {
            $n = (int) $valor;
            if ($n < 1 || $n > 3999) {
                $this->fail('El entero debe estar entre 1 y 3999.');
            }
            $map = [1000 => 'M', 900 => 'CM', 500 => 'D', 400 => 'CD', 100 => 'C', 90 => 'XC', 50 => 'L', 40 => 'XL', 10 => 'X', 9 => 'IX', 5 => 'V', 4 => 'IV', 1 => 'I'];
            $result = '';
            foreach ($map as $value => $symbol) {
                while ($n >= $value) {
                    $result .= $symbol;
                    $n -= $value;
                }
            }
            return ['tipo' => 'entero_a_romano', 'entrada' => $valor, 'resultado' => $result];
        }
        if (!preg_match('/^[IVXLCDM]+$/', $valor)) {
            $this->fail('El número romano contiene caracteres no válidos.');
        }
        $roman = ['I' => 1, 'V' => 5, 'X' => 10, 'L' => 50, 'C' => 100, 'D' => 500, 'M' => 1000];
        $total = 0;
        $length = strlen($valor);
        for ($i = 0; $i < $length; $i++) {
            $current = $roman[$valor[$i]] ?? 0;
            $next = $i + 1 < $length ? ($roman[$valor[$i + 1]] ?? 0) : 0;
            $total += $current < $next ? -$current : $current;
        }
        if ($total < 1 || $total > 3999) {
            $this->fail('El número romano está fuera del rango 1-3999.');
        }
        return ['tipo' => 'romano_a_entero', 'entrada' => $valor, 'resultado' => $total];
    }

    private function tens(int $n): string
    {
        $units = ['cero', 'uno', 'dos', 'tres', 'cuatro', 'cinco', 'seis', 'siete', 'ocho', 'nueve', 'diez', 'once', 'doce', 'trece', 'catorce', 'quince', 'dieciséis', 'diecisiete', 'dieciocho', 'diecinueve', 'veinte', 'veintiuno', 'veintidós', 'veintitrés', 'veinticuatro', 'veinticinco', 'veintiséis', 'veintisiete', 'veintiocho', 'veintinueve'];
        if ($n < 30) {
            return $units[$n];
        }
        $tens = [3 => 'treinta', 4 => 'cuarenta', 5 => 'cincuenta', 6 => 'sesenta', 7 => 'setenta', 8 => 'ochenta', 9 => 'noventa'];
        $ten = intdiv($n, 10);
        $unit = $n % 10;
        return $unit === 0 ? $tens[$ten] : $tens[$ten].' y '.$units[$unit];
    }

    private function under1000(int $n, bool $apocope = false): string
    {
        if ($n < 30) {
            $word = $this->tens($n);
            return $apocope && $word === 'uno' ? 'un' : ($apocope && $word === 'veintiuno' ? 'veintiún' : $word);
        }
        if ($n < 100) {
            return $this->tens($n);
        }
        $hundreds = [1 => 'ciento', 2 => 'doscientos', 3 => 'trescientos', 4 => 'cuatrocientos', 5 => 'quinientos', 6 => 'seiscientos', 7 => 'setecientos', 8 => 'ochocientos', 9 => 'novecientos'];
        $hundred = intdiv($n, 100);
        $rest = $n % 100;
        if ($hundred === 1 && $rest === 0) {
            return 'cien';
        }
        $word = $hundreds[$hundred];
        if ($rest === 0) {
            return $word;
        }
        return $word.' '.$this->under1000($rest, $apocope);
    }

    private function numberToWords(int $n, bool $apocope = false): string
    {
        if ($n === 0) {
            return 'cero';
        }
        if ($n < 1000) {
            return $this->under1000($n, $apocope);
        }
        $millions = intdiv($n, 1000000);
        $thousands = intdiv($n % 1000000, 1000);
        $rest = $n % 1000;
        $parts = [];
        if ($millions > 0) {
            $parts[] = $millions === 1 ? 'un millón' : $this->numberToWords($millions, true).' millones';
        }
        if ($thousands > 0) {
            $parts[] = $thousands === 1 ? 'mil' : $this->under1000($thousands, true).' mil';
        }
        if ($rest > 0) {
            $parts[] = $this->under1000($rest, $apocope);
        }
        return implode(' ', $parts);
    }

    #[McpTool(
        name: 'convertir_numero_a_letras',
        description: 'Convierte un entero de 0 a 999.999.999 a palabras en español.'
    )]
    public function convertirNumeroALetras(int $numero): array
    {
        if ($numero < 0 || $numero > 999999999) {
            $this->fail('El número debe estar entre 0 y 999.999.999.');
        }
        return ['numero' => $numero, 'letras' => $this->numberToWords($numero)];
    }

    private static function unitFactors(): array
    {
        return [
            'longitud' => ['mm' => 0.001, 'cm' => 0.01, 'm' => 1.0, 'km' => 1000.0, 'in' => 0.0254, 'ft' => 0.3048, 'yd' => 0.9144, 'mi' => 1609.344],
            'masa' => ['g' => 0.001, 'kg' => 1.0, 't' => 1000.0, 'oz' => 0.028349523125, 'lb' => 0.45359237, 'st' => 6.35029318],
            'superficie' => ['cm2' => 0.0001, 'm2' => 1.0, 'ha' => 10000.0, 'km2' => 1000000.0, 'in2' => 0.00064516, 'ft2' => 0.09290304, 'acre' => 4046.8564224],
            'volumen' => ['ml' => 0.001, 'l' => 1.0, 'm3' => 1000.0, 'cm3' => 0.001, 'galus' => 3.785411784, 'galuk' => 4.54609, 'floz' => 0.0295735295625],
            'velocidad' => ['ms' => 1.0, 'kmh' => 0.2777777777777778, 'mph' => 0.44704, 'kn' => 0.5144444444444445],
            'datos' => ['bit' => 0.125, 'byte' => 1.0, 'kb' => 1024.0, 'mb' => 1048576.0, 'gb' => 1073741824.0, 'tb' => 1099511627776.0],
            'tiempo' => ['s' => 1.0, 'min' => 60.0, 'h' => 3600.0, 'd' => 86400.0, 'wk' => 604800.0],
        ];
    }

    #[McpTool(
        name: 'convertir_unidades',
        description: 'Convierte unidades de longitud, masa, superficie, volumen, velocidad, datos o tiempo. Usa códigos como m, ft, kg, lb, kmh, mb, h; temperatura usa convertir_temperatura.'
    )]
    public function convertirUnidades(float $valor, string $desde, string $hasta): array
    {
        $from = strtolower(trim($desde));
        $to = strtolower(trim($hasta));
        foreach (self::unitFactors() as $category => $units) {
            if (isset($units[$from], $units[$to])) {
                return [
                    'categoria' => $category,
                    'valor' => $valor,
                    'desde' => $from,
                    'hasta' => $to,
                    'resultado' => $this->round(($valor * $units[$from]) / $units[$to], 6),
                    'tasa' => $this->round($units[$from] / $units[$to], 6),
                ];
            }
        }
        $this->fail('Unidades no reconocidas o de categorías distintas. Usa longitud, masa, superficie, volumen, velocidad, datos o tiempo.');
    }

    #[McpTool(
        name: 'contar_palabras',
        description: 'Cuenta palabras, caracteres con y sin espacios, oraciones y tiempo estimado de lectura (200 palabras/minuto).'
    )]
    public function contarPalabras(string $texto): array
    {
        $trimmed = trim($texto);
        $words = $trimmed === '' ? [] : preg_split('/\s+/u', $trimmed, -1, PREG_SPLIT_NO_EMPTY);
        $sentences = $trimmed === '' ? 0 : preg_split('/[.!?…]+/u', $trimmed, -1, PREG_SPLIT_NO_EMPTY);
        return [
            'palabras' => count($words),
            'caracteres_con_espacios' => mb_strlen($texto),
            'caracteres_sin_espacios' => mb_strlen(preg_replace('/\s+/u', '', $texto)),
            'oraciones_aproximadas' => count($sentences),
            'tiempo_lectura_min_aproximado' => $this->round(count($words) / 200, 1),
        ];
    }

    #[McpTool(
        name: 'convertir_texto',
        description: 'Transforma texto: mayusculas, minusculas, titulo, oracion, quitar_tildes o limpiar_espacios.'
    )]
    public function convertirTexto(string $texto, string $transformacion): array
    {
        $result = match (strtolower($transformacion)) {
            'mayusculas' => mb_strtoupper($texto, 'UTF-8'),
            'minusculas' => mb_strtolower($texto, 'UTF-8'),
            'titulo' => preg_replace_callback('/(^|[\s(\[{¿¡"«\'—–])([a-záéíóúüñ])/u', static fn (array $m): string => $m[1].mb_strtoupper($m[2], 'UTF-8'), mb_strtolower($texto, 'UTF-8')),
            'oracion' => preg_replace_callback('/(^|[\n.!?…¿¡]\s*)([a-záéíóúüñ])/u', static fn (array $m): string => $m[1].mb_strtoupper($m[2], 'UTF-8'), mb_strtolower($texto, 'UTF-8')),
            'quitar_tildes' => strtr($texto, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'ñ' => 'ñ', 'Ñ' => 'Ñ']),
            'limpiar_espacios' => trim(preg_replace('/\n{3,}/u', "\n\n", preg_replace('/ *\n */u', "\n", preg_replace('/[^\S\n]+/u', ' ', $texto)))),
            default => $this->fail('Transformación no válida. Usa mayusculas, minusculas, titulo, oracion, quitar_tildes o limpiar_espacios.'),
        };
        return ['transformacion' => strtolower($transformacion), 'resultado' => $result];
    }

    #[McpTool(
        name: 'generar_contrasena',
        description: 'Genera una contraseña aleatoria localmente. longitud entre 8 y 128; permite elegir mayúsculas, números y símbolos.'
    )]
    public function generarContrasena(int $longitud = 16, bool $mayusculas = true, bool $numeros = true, bool $simbolos = true): array
    {
        if ($longitud < 8 || $longitud > 128) {
            $this->fail('La longitud debe estar entre 8 y 128 caracteres.');
        }
        $chars = 'abcdefghijklmnopqrstuvwxyz';
        if ($mayusculas) $chars .= 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        if ($numeros) $chars .= '0123456789';
        if ($simbolos) $chars .= '!@#$%^&*()-_=+[]{};:,.?';
        $password = '';
        for ($i = 0; $i < $longitud; $i++) {
            $password .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return ['contrasena' => $password, 'longitud' => $longitud, 'nota' => 'Se genera en el servidor y no se guarda. Idealmente guárdala en un gestor de contraseñas.'];
    }
}

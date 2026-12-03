<?php

namespace Model;

/**
 * Cliente con acceso al portal (tabla `clientes` de cotizaciones).
 *
 * Contrato (cotizaciones/GUIA.md): inicio de sesion con `email` +
 * `portal_contrasena` (bcrypt). NULL = sin acceso. `email` NO es unico.
 *
 * El portal tambien lee el descuento global (`descuento_pct`) y los datos
 * fiscales del receptor (`rfc`, `codigo_postal`, `regimen_fiscal`,
 * `uso_cfdi`). Si el cliente pide factura y le faltan datos, el portal se los
 * pide y actualiza su ficha.
 */
class Cliente extends ModeloDB
{
    /** Regimenes del catalogo SAT aceptados para el receptor (CFDI 4.0). */
    public const REGIMENES = [
        '601', '603', '605', '606', '607', '608', '609', '610', '611', '612',
        '613', '614', '615', '616', '620', '621', '622', '623', '624', '625',
        '626', '628', '629', '630',
    ];

    /** Usos del CFDI aceptados para el receptor (CFDI 4.0). */
    public const USOS_CFDI = [
        'G01' => 'G01 · Adquisición de mercancías',
        'G02' => 'G02 · Devoluciones, descuentos o bonificaciones',
        'G03' => 'G03 · Gastos en general',
        'D01' => 'D01 · Honorarios médicos, dentales y gastos hospitalarios',
        'D02' => 'D02 · Gastos médicos por incapacidad o discapacidad',
        'D03' => 'D03 · Gastos funerales',
        'D04' => 'D04 · Donativos',
        'D05' => 'D05 · Intereses reales de créditos hipotecarios (casa habitación)',
        'D06' => 'D06 · Aportaciones voluntarias al SAR',
        'D07' => 'D07 · Primas de seguros de gastos médicos',
        'D08' => 'D08 · Gastos de transportación escolar obligatoria',
        'D09' => 'D09 · Depósitos en cuentas de ahorro y planes de pensiones',
        'D10' => 'D10 · Pagos por servicios educativos (colegiaturas)',
        'I01' => 'I01 · Construcciones',
        'I02' => 'I02 · Mobiliario y equipo de oficina',
        'I03' => 'I03 · Equipo de transporte',
        'I04' => 'I04 · Equipo de computación y accesorios',
        'I05' => 'I05 · Dados, troqueles, moldes y herramental',
        'I06' => 'I06 · Comunicaciones telefónicas',
        'I07' => 'I07 · Comunicaciones satelitales',
        'I08' => 'I08 · Otra maquinaria y equipo',
        'S01' => 'S01 · Sin efectos fiscales',
        'CP01' => 'CP01 · Pagos',
        'CN01' => 'CN01 · Nómina',
        'P01' => 'P01 · Por definir',
    ];

    public int $id = 0;
    public string $nombre = '';
    public ?string $nombre_empresa = null;
    public float $descuento_pct = 0;
    public ?string $rfc = null;
    public ?string $codigo_postal = null;
    public ?string $regimen_fiscal = null;
    public ?string $uso_cfdi = null;
    public ?string $email = null;
    public ?string $telefono = null;
    private ?string $hash = null;

    private const COLUMNAS = 'id, nombre, nombre_empresa, email, telefono, descuento_pct, rfc, codigo_postal, regimen_fiscal, uso_cfdi, portal_contrasena';

    /** @var string[] Errores de la ultima actualizacion de datos fiscales. */
    private static array $errores = [];

    public function __construct(array $fila = [])
    {
        $this->id = (int) ($fila['id'] ?? 0);
        $this->nombre = (string) ($fila['nombre'] ?? '');
        $this->nombre_empresa = $fila['nombre_empresa'] ?? null;
        $this->descuento_pct = (float) ($fila['descuento_pct'] ?? 0);
        $this->rfc = $fila['rfc'] ?? null;
        $this->codigo_postal = $fila['codigo_postal'] ?? null;
        $this->regimen_fiscal = $fila['regimen_fiscal'] ?? null;
        $this->uso_cfdi = $fila['uso_cfdi'] ?? null;
        $this->email = $fila['email'] ?? null;
        $this->telefono = $fila['telefono'] ?? null;
        $this->hash = $fila['portal_contrasena'] ?? null;
    }

    public static function errores(): array
    {
        return self::$errores;
    }

    public static function buscar(int $id): ?self
    {
        $fila = static::fila(
            'SELECT ' . self::COLUMNAS . ' FROM clientes WHERE id = ? AND portal_contrasena IS NOT NULL',
            'i',
            [$id]
        );
        return $fila ? new self($fila) : null;
    }

    /**
     * Devuelve el cliente si exactamente uno de los registros con ese correo
     * tiene esa contrasena.
     */
    public static function autenticar(string $email, string $contrasena): ?self
    {
        $email = trim($email);
        if ($email === '' || $contrasena === '') {
            return null;
        }

        $filas = static::filas(
            'SELECT ' . self::COLUMNAS . ' FROM clientes WHERE email = ? AND portal_contrasena IS NOT NULL',
            's',
            [$email]
        );

        if (!$filas) {
            // Mismo costo que un intento real: no revela si el correo existe
            password_verify($contrasena, password_hash('sin-cliente', PASSWORD_BCRYPT));
            return null;
        }

        $coincidencias = array_filter($filas, fn(array $f) => password_verify($contrasena, (string) $f['portal_contrasena']));

        return count($coincidencias) === 1 ? new self(array_values($coincidencias)[0]) : null;
    }

    public function verificar(string $contrasena): bool
    {
        return $this->hash !== null && password_verify($contrasena, $this->hash);
    }

    public function cambiarContrasena(string $nueva): void
    {
        $hash = password_hash($nueva, PASSWORD_BCRYPT);
        static::ejecutar(
            'UPDATE clientes SET portal_contrasena = ?, portal_actualizada_en = NOW() WHERE id = ?',
            'si',
            [$hash, $this->id]
        );
        $this->hash = $hash;
    }

    /** Cambia si cambia la contrasena: invalida las demas sesiones. */
    public function huella(): string
    {
        return hash('sha256', (string) $this->hash);
    }

    public function nombreVisible(): string
    {
        return $this->nombre !== '' ? $this->nombre : (string) $this->nombre_empresa;
    }

    /** @return string[] errores de la nueva contrasena */
    public static function validarNueva(string $nueva, string $confirmacion): array
    {
        $errores = [];
        if (mb_strlen($nueva) < 8) {
            $errores[] = 'La nueva contraseña debe tener al menos 8 caracteres.';
        }
        if (mb_strlen($nueva) > 72) {
            $errores[] = 'La nueva contraseña no puede tener más de 72 caracteres.';
        }
        if ($nueva !== $confirmacion) {
            $errores[] = 'La confirmación no coincide.';
        }
        return $errores;
    }

    /* ------------------------------------------------------------------
     * Datos fiscales para facturar
     * ---------------------------------------------------------------- */

    /** @return array{rfc: string, razon_social: string, codigo_postal: string, regimen_fiscal: string, uso_cfdi: string} */
    public function datosFiscales(): array
    {
        $razon = trim((string) $this->nombre_empresa);
        if ($razon === '') {
            $razon = trim($this->nombre);
        }

        return [
            'rfc' => trim((string) $this->rfc),
            'razon_social' => $razon,
            'codigo_postal' => trim((string) $this->codigo_postal),
            'regimen_fiscal' => strtoupper(trim((string) $this->regimen_fiscal)),
            'uso_cfdi' => strtoupper(trim((string) $this->uso_cfdi)),
        ];
    }

    /** ¿La ficha ya tiene todo lo necesario para emitir el CFDI del receptor? */
    public function datosFiscalesCompletos(): bool
    {
        return $this->validarDatosFiscales($this->datosFiscales(), false) === [];
    }

    /**
     * Valida los datos fiscales del receptor.
     *
     * @param array{rfc?: string, razon_social?: string, codigo_postal?: string, regimen_fiscal?: string, uso_cfdi?: string} $datos
     * @return string[]
     */
    public function validarDatosFiscales(array $datos, bool $verificarUnico = true): array
    {
        $errores = [];
        $rfc = self::normalizarRfc((string) ($datos['rfc'] ?? ''));
        $razon = trim((string) ($datos['razon_social'] ?? ''));
        $cp = trim((string) ($datos['codigo_postal'] ?? ''));
        $regimen = strtoupper(trim((string) ($datos['regimen_fiscal'] ?? '')));
        $uso = strtoupper(trim((string) ($datos['uso_cfdi'] ?? '')));

        if ($rfc === '') {
            $errores[] = 'Escribe el RFC con el que se emitirá la factura.';
        } elseif (!self::rfcConFormato($rfc)) {
            $errores[] = 'El RFC no tiene un formato válido.';
        } elseif ($verificarUnico) {
            $duplicado = static::fila(
                'SELECT id FROM clientes
                  WHERE UPPER(REPLACE(REPLACE(REPLACE(rfc, "-", ""), " ", ""), ".", "")) = ?
                    AND id <> ?
                  LIMIT 1',
                'si',
                [$rfc, $this->id]
            );
            if ($duplicado) {
                $errores[] = 'El RFC «' . $rfc . '» ya está registrado en otra ficha. Revisa tus datos o contáctanos.';
            }
        }

        if ($razon === '') {
            $errores[] = 'Escribe la razón social que aparecerá en la factura.';
        } elseif (mb_strlen($razon) < 3) {
            $errores[] = 'La razón social debe tener al menos 3 caracteres.';
        } elseif (mb_strlen($razon) > 150) {
            $errores[] = 'La razón social no puede pasar de 150 caracteres.';
        }

        if ($cp === '' || $cp === '00000' || preg_match('/^\d{5}$/', $cp) !== 1) {
            $errores[] = 'El código postal fiscal debe tener 5 dígitos.';
        }

        if ($regimen === '' || !in_array($regimen, self::REGIMENES, true)) {
            $errores[] = 'Selecciona un régimen fiscal válido del catálogo del SAT.';
        }

        if ($uso === '' || !isset(self::USOS_CFDI[$uso])) {
            $errores[] = 'Selecciona un uso del CFDI válido del catálogo del SAT.';
        }

        return $errores;
    }

    /**
     * Guarda los datos fiscales capturados en el portal en la ficha del cliente.
     * La razón social se guarda en `nombre_empresa` (el mismo campo que usa el
     * panel al facturar).
     */
    public function actualizarDatosFiscales(array $datos): bool
    {
        self::$errores = [];

        $errores = $this->validarDatosFiscales($datos);
        if ($errores) {
            self::$errores = $errores;
            return false;
        }

        $rfc = self::normalizarRfc((string) ($datos['rfc'] ?? ''));
        $razon = trim((string) ($datos['razon_social'] ?? ''));
        $cp = trim((string) ($datos['codigo_postal'] ?? ''));
        $regimen = strtoupper(trim((string) ($datos['regimen_fiscal'] ?? '')));
        $uso = strtoupper(trim((string) ($datos['uso_cfdi'] ?? '')));

        try {
            static::ejecutar(
                'UPDATE clientes
                    SET rfc = ?, nombre_empresa = ?, codigo_postal = ?, regimen_fiscal = ?, uso_cfdi = ?
                  WHERE id = ?',
                'sssssi',
                [$rfc, $razon, $cp, $regimen, $uso, $this->id]
            );
        } catch (\mysqli_sql_exception $e) {
            error_log('[Cliente::actualizarDatosFiscales] ' . $e->getMessage());
            self::$errores[] = 'No fue posible guardar tus datos fiscales. Inténtalo de nuevo.';
            return false;
        }

        $this->rfc = $rfc;
        $this->nombre_empresa = $razon;
        $this->codigo_postal = $cp;
        $this->regimen_fiscal = $regimen;
        $this->uso_cfdi = $uso;

        return true;
    }

    /** @return array{rfc: string, razon_social: string, codigo_postal: string, regimen_fiscal: string, uso_cfdi: string} */
    public static function fiscalDesdePost(array $post): array
    {
        return [
            'rfc' => trim((string) ($post['fiscal_rfc'] ?? '')),
            'razon_social' => trim((string) ($post['fiscal_razon_social'] ?? '')),
            'codigo_postal' => trim((string) ($post['fiscal_codigo_postal'] ?? '')),
            'regimen_fiscal' => strtoupper(trim((string) ($post['fiscal_regimen_fiscal'] ?? ''))),
            'uso_cfdi' => strtoupper(trim((string) ($post['fiscal_uso_cfdi'] ?? ''))),
        ];
    }

    private static function normalizarRfc(string $rfc): string
    {
        return strtoupper(preg_replace('/[\s\-.]/u', '', trim($rfc)) ?? '');
    }

    private static function rfcConFormato(string $rfc): bool
    {
        $rfc = self::normalizarRfc($rfc);
        if (in_array($rfc, ['XAXX010101000', 'XEXX010101000'], true)) {
            return true;
        }
        return preg_match('/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/u', $rfc) === 1;
    }
}

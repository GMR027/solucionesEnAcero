<?php
/** @var array<string, \Model\ProductoVenta[]> $grupos */
/** @var float $descuentoPct */
/** @var bool $solicitaFactura */
/** @var array{rfc: string, razon_social: string, codigo_postal: string, regimen_fiscal: string, uso_cfdi: string} $fiscal */
/** @var bool $fiscalCompleto */
/** @var string[] $erroresFiscales */
/** @var bool $abrirModalFiscal */
$tituloCuenta = 'Nuevo pedido';
$subtituloCuenta = 'Elige productos y cantidades. Los precios son de lista; te confirmamos el pedido antes de surtirlo.';
$pestana = 'nuevo';
include __DIR__ . '/../templates/cuenta-header.php';
?>

<section class="seccion seccion--compacta">
  <div class="contenedor">
    <?php foreach ($errores as $error): ?>
      <p class="alerta alerta--error" role="alert"><?= s($error) ?></p>
    <?php endforeach; ?>

    <form class="pedido-form" method="post" action="/mi-cuenta/pedidos/nuevo"
          data-pedido
          data-iva="<?= s((string) $iva) ?>"
          data-descuento-pct="<?= s((string) $descuentoPct) ?>"
          data-fiscal-completo="<?= $fiscalCompleto ? '1' : '0' ?>"
          data-abrir-modal-fiscal="<?= $abrirModalFiscal ? '1' : '0' ?>">
      <?= csrf_campo() ?>

      <input type="hidden" name="fiscal_rfc" value="<?= s($fiscal['rfc']) ?>" data-fiscal-hidden="rfc">
      <input type="hidden" name="fiscal_razon_social" value="<?= s($fiscal['razon_social']) ?>" data-fiscal-hidden="razon_social">
      <input type="hidden" name="fiscal_codigo_postal" value="<?= s($fiscal['codigo_postal']) ?>" data-fiscal-hidden="codigo_postal">
      <input type="hidden" name="fiscal_regimen_fiscal" value="<?= s($fiscal['regimen_fiscal']) ?>" data-fiscal-hidden="regimen_fiscal">
      <input type="hidden" name="fiscal_uso_cfdi" value="<?= s($fiscal['uso_cfdi']) ?>" data-fiscal-hidden="uso_cfdi">

      <div class="pedido-form__productos">
        <?php foreach ($grupos as $categoria => $productos): ?>
          <fieldset class="grupo-pedido">
            <legend class="grupo-pedido__titulo"><?= s($categoria) ?></legend>
            <?php foreach ($productos as $producto):
                $cantidad = (int) ($cantidades[$producto->id] ?? 0);
                $disponible = $producto->disponible();
                $agotado = $disponible < 1;
                if ($agotado) {
                    $cantidad = 0;
                }
                ?>
              <div class="linea-pedido <?= $cantidad > 0 ? 'is-seleccionada' : '' ?> <?= $agotado ? 'is-agotada' : '' ?>"
                   data-linea data-precio="<?= s((string) $producto->precio) ?>" data-disponible="<?= $disponible ?>" data-unidad="<?= s($producto->unidad) ?>">
                <div class="linea-pedido__imagen">
                  <?php if ($producto->imagen()): ?><img src="<?= s($producto->imagen()) ?>" alt="" loading="lazy" width="80" height="80"><?php endif; ?>
                </div>
                <div class="linea-pedido__info">
                  <span class="linea-pedido__sku"><?= s($producto->sku) ?></span>
                  <label class="linea-pedido__nombre" for="cant-<?= $producto->id ?>"><?= s($producto->nombre) ?></label>
                  <span class="linea-pedido__precio"><?= dinero($producto->precio) ?> / <?= s($producto->unidad) ?></span>
                  <?php if ($agotado): ?><span class="linea-pedido__agotado">No disponible por el momento</span><?php endif; ?>
                </div>
                <div class="cantidad">
                  <button type="button" class="cantidad__boton" data-menos aria-label="Quitar uno de <?= s($producto->nombre) ?>" <?= $agotado ? 'disabled' : '' ?>><?= icono('menos') ?></button>
                  <input class="cantidad__control" type="number" inputmode="numeric" min="0" max="<?= \Model\Pedido::MAX_CANTIDAD ?>" step="1"
                         id="cant-<?= $producto->id ?>" name="cantidad[<?= $producto->id ?>]" value="<?= $cantidad ?>" data-cantidad <?= $agotado ? 'disabled' : '' ?>>
                  <button type="button" class="cantidad__boton" data-mas aria-label="Agregar uno de <?= s($producto->nombre) ?>" <?= $agotado ? 'disabled' : '' ?>><?= icono('mas') ?></button>
                </div>
                <span class="linea-pedido__importe" data-importe><?= $cantidad ? dinero($cantidad * $producto->precio) : '' ?></span>
                <p class="linea-pedido__aviso" data-aviso role="alert" aria-live="polite"></p>
              </div>
            <?php endforeach; ?>
          </fieldset>
        <?php endforeach; ?>
      </div>

      <aside class="resumen tarjeta" id="resumen" aria-label="Resumen del pedido">
        <h2 class="tarjeta__titulo"><?= icono('carrito') ?> Tu pedido</h2>
        <dl class="resumen__importes">
          <div><dt>Productos</dt><dd data-total-piezas>0</dd></div>
          <div><dt>Subtotal</dt><dd data-subtotal>$0.00</dd></div>
          <?php if ($descuentoPct > 0): ?>
            <div data-fila-descuento>
              <dt>Descuento (<?= number_format($descuentoPct, 2) ?> %)</dt>
              <dd data-descuento-monto>$0.00</dd>
            </div>
          <?php endif; ?>
          <div data-fila-base <?= $solicitaFactura ? '' : 'hidden' ?>>
            <dt>Importe sin IVA</dt><dd data-base>$0.00</dd>
          </div>
          <div data-fila-iva <?= $solicitaFactura ? '' : 'hidden' ?>>
            <dt>IVA (<?= (int) $iva ?> %)</dt><dd data-iva-monto>$0.00</dd>
          </div>
          <div class="resumen__total"><dt>Total</dt><dd data-total>$0.00</dd></div>
        </dl>

        <div class="campo campo--casilla">
          <label class="casilla" for="solicitar_factura">
            <input type="checkbox" id="solicitar_factura" name="solicitar_factura" value="1"
                   data-solicitar-factura <?= $solicitaFactura ? 'checked' : '' ?>>
            <span>
              <strong>Solicitar factura</strong>
              <small>Si la solicitas, el total incluirá IVA (<?= (int) $iva ?> %). Si no, la venta será sin IVA.</small>
            </span>
          </label>
          <button class="enlace-boton" type="button" data-abrir-modal="modal-fiscal">Editar datos fiscales</button>
        </div>

        <div class="campo">
          <label class="campo__etiqueta" for="sucursal">Sucursal de entrega (opcional)</label>
          <input class="campo__control" type="text" id="sucursal" name="sucursal" maxlength="<?= \Model\Pedido::MAX_SUCURSAL ?>"
                 value="<?= s($sucursal) ?>" placeholder="¿Se entregará en alguna sucursal en específico? Ej. Sucursal Centro">
        </div>
        <div class="campo">
          <label class="campo__etiqueta" for="ubicacion">Ubicación de entrega</label>
          <select class="campo__control" id="ubicacion" name="ubicacion">
            <?php foreach (\Model\Pedido::UBICACIONES as $opcion): ?>
              <option value="<?= s($opcion) ?>" <?= $ubicacion === $opcion ? 'selected' : '' ?>><?= s($opcion) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="campo">
          <label class="campo__etiqueta" for="comentarios">Comentarios (opcional)</label>
          <textarea class="campo__control" id="comentarios" name="comentarios" rows="3" maxlength="<?= \Model\Pedido::MAX_COMENTARIOS ?>" placeholder="Horario, referencia de obra…"><?= s($comentarios) ?></textarea>
        </div>
        <button class="boton boton--primario boton--bloque" type="submit" data-enviar>Enviar pedido <?= icono('flecha') ?></button>
        <p class="resumen__nota"><?= $descuentoPct > 0 ? 'Tu descuento de cliente se aplica al total. ' : '' ?>El IVA se agrega solo si solicitas factura. El total final se confirma al cotizar.</p>
      </aside>
    </form>
  </div>
</section>

<dialog class="modal modal--fiscal" id="modal-fiscal" aria-labelledby="modal-fiscal-titulo">
  <div class="modal__info">
    <button class="modal__cerrar" type="button" data-cerrar-modal aria-label="Cerrar"><?= icono('cerrar') ?></button>
    <h2 class="modal__titulo" id="modal-fiscal-titulo">Datos fiscales</h2>
    <p class="modal__subtitulo">Estos datos se usarán para emitir tu factura (CFDI). Puedes corregirlos cuando quieras.</p>

    <?php foreach ($erroresFiscales as $error): ?>
      <p class="alerta alerta--error" role="alert"><?= s($error) ?></p>
    <?php endforeach; ?>

    <div class="formulario" data-form-fiscal>
      <div class="campo">
        <label class="campo__etiqueta" for="fiscal_rfc">RFC</label>
        <input class="campo__control" type="text" id="fiscal_rfc" value="<?= s($fiscal['rfc']) ?>"
               maxlength="20" required style="text-transform:uppercase" data-fiscal-modal="rfc"
               placeholder="XAXX010101000" autocomplete="off">
      </div>
      <div class="campo">
        <label class="campo__etiqueta" for="fiscal_razon_social">Razón social</label>
        <input class="campo__control" type="text" id="fiscal_razon_social" value="<?= s($fiscal['razon_social']) ?>"
               maxlength="150" minlength="3" required data-fiscal-modal="razon_social"
               placeholder="Nombre o razón social que aparecerá en la factura">
      </div>
      <div class="campo">
        <label class="campo__etiqueta" for="fiscal_codigo_postal">Código postal fiscal</label>
        <input class="campo__control" type="text" id="fiscal_codigo_postal" value="<?= s($fiscal['codigo_postal']) ?>"
               maxlength="5" inputmode="numeric" pattern="\d{5}" required data-fiscal-modal="codigo_postal"
               placeholder="00000">
      </div>
      <div class="campo">
        <label class="campo__etiqueta" for="fiscal_regimen_fiscal">Régimen fiscal</label>
        <select class="campo__control" id="fiscal_regimen_fiscal" required data-fiscal-modal="regimen_fiscal">
          <option value="">— Selecciona —</option>
          <?php foreach (\Model\Cliente::REGIMENES as $clave): ?>
            <option value="<?= s($clave) ?>" <?= $fiscal['regimen_fiscal'] === $clave ? 'selected' : '' ?>><?= s($clave) ?></option>
          <?php endforeach; ?>
        </select>
        <span class="campo__ayuda">Clave del régimen del receptor en el catálogo del SAT (por ejemplo, 601).</span>
      </div>
      <div class="campo">
        <label class="campo__etiqueta" for="fiscal_uso_cfdi">Uso del CFDI</label>
        <select class="campo__control" id="fiscal_uso_cfdi" required data-fiscal-modal="uso_cfdi">
          <option value="">— Selecciona —</option>
          <?php foreach (\Model\Cliente::USOS_CFDI as $clave => $texto): ?>
            <option value="<?= s($clave) ?>" <?= $fiscal['uso_cfdi'] === $clave ? 'selected' : '' ?>><?= s($texto) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="modal__acciones">
      <button class="boton boton--contorno" type="button" data-cerrar-modal data-cancelar-fiscal>Cancelar</button>
      <button class="boton boton--primario" type="button" data-guardar-fiscal>Usar estos datos</button>
    </div>
  </div>
</dialog>

<a class="barra-total" href="#resumen" data-barra-total>
  <span>Cant. <span data-total-piezas>0</span> · <strong data-total>$0.00</strong></span>
  <span class="barra-total__accion">Revisar y enviar <?= icono('flecha') ?></span>
</a>

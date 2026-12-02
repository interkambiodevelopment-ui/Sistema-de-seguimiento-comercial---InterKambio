"""Interfaz web del seguimiento comercial de Interkambio (solo librería estándar).

Uso:  python app.py [--db interkambio.db] [--puerto 8000] [--demo]
      --demo  carga datos de ejemplo si la base está vacía
"""
import argparse
import csv
import io
import threading
from datetime import date
from html import escape as e
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import parse_qs, urlparse

import crm

CSS = """
*{box-sizing:border-box}body{font:15px/1.45 system-ui,sans-serif;margin:0;background:#f4f6f9;color:#1f2933}
header{background:#12355b;color:#fff;padding:12px 24px;display:flex;gap:24px;align-items:center}
header b{font-size:18px}header a{color:#cfe3ff;text-decoration:none}header a:hover{color:#fff}
main{max-width:1100px;margin:20px auto;padding:0 16px}
h1{font-size:22px;margin:0 0 14px}h2{font-size:16px;margin:22px 0 8px}
.card{background:#fff;border:1px solid #dde3ea;border-radius:8px;padding:14px 16px;margin-bottom:14px}
table{width:100%;border-collapse:collapse;background:#fff;border:1px solid #dde3ea;border-radius:8px}
th,td{padding:8px 10px;border-bottom:1px solid #eef1f5;text-align:left;vertical-align:top}
th{background:#f0f3f8;font-size:13px;color:#52606d}
.kpis{display:flex;gap:12px;flex-wrap:wrap;margin-bottom:14px}
.kpi{background:#fff;border:1px solid #dde3ea;border-radius:8px;padding:10px 16px;min-width:130px}
.kpi b{display:block;font-size:24px}.kpi span{font-size:12px;color:#52606d}
.tag{display:inline-block;padding:2px 8px;border-radius:10px;font-size:12px;background:#e4e7eb}
.e-Nuevo{background:#dbeafe}.e-Contactado{background:#e0e7ff}.e-Cotización{background:#fef3c7}
.e-Negociación{background:#fde68a}.e-Ganado{background:#bbf7d0}.e-Perdido{background:#fecaca}
.venc{color:#b42318;font-weight:600}.hoy{color:#b54708;font-weight:600}
form.inline{display:flex;gap:8px;flex-wrap:wrap;align-items:end}
label{display:flex;flex-direction:column;font-size:12px;color:#52606d;gap:3px}
input,select,textarea{font:inherit;padding:6px 8px;border:1px solid #c3ccd6;border-radius:6px;background:#fff}
button,.btn{font:inherit;padding:7px 14px;border:0;border-radius:6px;background:#12355b;color:#fff;cursor:pointer;text-decoration:none}
button.sec{background:#52606d}.err{background:#fee4e2;border:1px solid #fda29b;padding:10px;border-radius:6px;margin-bottom:12px}
.ok{background:#d1fadf;border:1px solid #6ce9a6;padding:10px;border-radius:6px;margin-bottom:12px}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:12px}.muted{color:#7b8794}
"""


def page(titulo, cuerpo, aviso="", error=""):
    msg = (f'<div class="err">{e(error)}</div>' if error else "") + \
          (f'<div class="ok">{e(aviso)}</div>' if aviso else "")
    return f"""<!doctype html><html lang="es"><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1"><title>{e(titulo)} · Interkambio CRM</title>
<style>{CSS}</style><header><b>Interkambio · Seguimiento comercial</b>
<a href="/">Recordatorios</a><a href="/prospectos">Prospectos</a>
<a href="/prospectos/nuevo">+ Nuevo prospecto</a><a href="/embudo">Embudo</a></header>
<main>{msg}{cuerpo}</main></html>"""


def tag_estado(est):
    return f'<span class="tag e-{e(est.split()[0])}">{e(est)}</span>'


def opciones(lista, sel=None, vacio=None):
    o = f'<option value="">{e(vacio)}</option>' if vacio else ""
    return o + "".join(f'<option{" selected" if x == sel else ""}>{e(x)}</option>' for x in lista)


def money(v):
    return f"S/ {v:,.0f}"


def fecha_txt(iso, hoy):
    if not iso:
        return "—"
    dif = (date.fromisoformat(iso) - hoy).days
    cls = "venc" if dif < 0 else "hoy" if dif == 0 else ""
    extra = f" (hace {-dif} d)" if dif < 0 else " (hoy)" if dif == 0 else f" (en {dif} d)"
    return f'<span class="{cls}">{e(iso)}{extra}</span>'


def fila_prospecto(p, hoy, extra=""):
    return (f'<tr><td><a href="/prospectos/{p["id"]}"><b>{e(p["nombre"])}</b></a><br>'
            f'<span class="muted">{e(p["empresa"] or "")}</span></td><td>{e(p["servicio"])}</td>'
            f'<td>{tag_estado(p["estado"])}</td><td>{fecha_txt(p["proximo_seguimiento"], hoy)}</td>'
            f'<td>{e(p["telefono"] or "")}<br><span class="muted">{e(p["email"] or "")}</span></td>{extra}</tr>')


def tabla(lista, hoy, vacio):
    if not lista:
        return f'<p class="muted">{e(vacio)}</p>'
    return ("<table><tr><th>Prospecto</th><th>Servicio</th><th>Estado</th><th>Próx. seguimiento</th>"
            "<th>Contacto</th></tr>" + "".join(fila_prospecto(p, hoy) for p in lista) + "</table>")


class App(BaseHTTPRequestHandler):
    conn = None
    lock = threading.Lock()

    # ------------------------------------------------------------ utilidades HTTP
    def hoy(self):
        return date.today()

    def enviar(self, html, status=200, tipo="text/html; charset=utf-8", extra=None):
        data = html.encode("utf-8")
        self.send_response(status)
        self.send_header("Content-Type", tipo)
        self.send_header("Content-Length", str(len(data)))
        for k, v in (extra or {}).items():
            self.send_header(k, v)
        self.end_headers()
        self.wfile.write(data)

    def redirigir(self, url):
        self.send_response(303)
        self.send_header("Location", url)
        self.end_headers()

    def log_message(self, *a):
        pass

    # ------------------------------------------------------------ GET
    def do_GET(self):
        u = urlparse(self.path)
        q = {k: v[0] for k, v in parse_qs(u.query).items()}
        partes = [x for x in u.path.split("/") if x]
        aviso, error = q.get("ok", ""), q.get("error", "")
        try:
            with self.lock:
                if not partes:
                    return self.enviar(self.vista_inicio(aviso, error))
                if partes == ["prospectos"]:
                    return self.enviar(self.vista_lista(q, aviso, error))
                if partes == ["prospectos", "nuevo"]:
                    return self.enviar(self.vista_nuevo({}, error))
                if len(partes) == 2 and partes[0] == "prospectos" and partes[1].isdigit():
                    return self.enviar(self.vista_detalle(int(partes[1]), aviso, error))
                if partes == ["embudo"]:
                    return self.enviar(self.vista_embudo())
                if partes == ["exportar.csv"]:
                    return self.exportar()
            self.enviar(page("No encontrado", "<h1>Página no encontrada</h1>"), 404)
        except ValueError as ex:
            self.enviar(page("Error", f"<h1>Error</h1><p>{e(str(ex))}</p>"), 404)

    # ------------------------------------------------------------ POST
    def do_POST(self):
        n = int(self.headers.get("Content-Length", 0))
        f = {k: v[0].strip() for k, v in parse_qs(self.rfile.read(n).decode("utf-8")).items()}
        partes = [x for x in urlparse(self.path).path.split("/") if x]
        from urllib.parse import quote
        try:
            with self.lock:
                if partes == ["prospectos"]:
                    try:
                        pid = crm.crear_prospecto(
                            self.conn, f.get("nombre"), f.get("servicio"), f.get("empresa", ""),
                            f.get("telefono", ""), f.get("email", ""), f.get("origen", "Otro"),
                            f.get("valor_estimado") or 0, f.get("notas", ""),
                            f.get("proximo_seguimiento") or None, hoy=self.hoy())
                    except ValueError as ex:
                        return self.enviar(self.vista_nuevo(f, str(ex)), 400)
                    return self.redirigir(f"/prospectos/{pid}?ok=" + quote("Prospecto registrado"))
                if len(partes) == 3 and partes[0] == "prospectos" and partes[1].isdigit():
                    pid, accion = int(partes[1]), partes[2]
                    base = f"/prospectos/{pid}"
                    if accion == "contacto":
                        seg = crm.registrar_contacto(
                            self.conn, pid, f.get("medio"), f.get("resumen"),
                            f.get("proximo_seguimiento") or None, f.get("nuevo_estado") or None,
                            f.get("fecha") or None, hoy=self.hoy())
                        msg = f"Contacto registrado. Próximo seguimiento: {seg}" if seg else "Contacto registrado"
                    elif accion == "estado":
                        crm.cambiar_estado(self.conn, pid, f.get("estado"), f.get("motivo", ""), hoy=self.hoy())
                        msg = "Estado actualizado"
                    elif accion == "reprogramar":
                        crm.reprogramar(self.conn, pid, f.get("fecha"), hoy=self.hoy())
                        msg = "Seguimiento reprogramado"
                    else:
                        return self.enviar(page("No encontrado", "<h1>No encontrado</h1>"), 404)
                    return self.redirigir(f"{base}?ok=" + quote(msg))
            self.enviar(page("No encontrado", "<h1>No encontrado</h1>"), 404)
        except ValueError as ex:
            ref = urlparse(self.path).path.rsplit("/", 1)[0]
            self.redirigir(f"{ref}?error=" + quote(str(ex)))

    # ------------------------------------------------------------ vistas
    def vista_inicio(self, aviso, error):
        hoy = self.hoy()
        r = crm.recordatorios(self.conn, hoy)
        res = crm.resumen_embudo(self.conn)
        abiertas = sum(res["por_estado"][s]["cantidad"] for s in crm.ESTADOS_ABIERTOS)
        valor = sum(res["por_estado"][s]["valor"] for s in crm.ESTADOS_ABIERTOS)
        kpis = "".join(f'<div class="kpi"><b>{v}</b><span>{k}</span></div>' for k, v in [
            ("Seguimientos vencidos", len(r["vencidos"])), ("Para hoy", len(r["hoy"])),
            ("Próximos 3 días", len(r["proximos"])), ("Oportunidades abiertas", abiertas),
            ("Valor en curso", money(valor))])
        cuerpo = (f"<h1>Recordatorios · {hoy:%d/%m/%Y}</h1><div class='kpis'>{kpis}</div>"
                  f"<h2>🔴 Vencidos</h2>{tabla(r['vencidos'], hoy, 'Nada vencido. ¡Al día!')}"
                  f"<h2>🟠 Para hoy</h2>{tabla(r['hoy'], hoy, 'Sin seguimientos para hoy.')}"
                  f"<h2>🟢 Próximos 3 días</h2>{tabla(r['proximos'], hoy, 'Nada programado.')}")
        if r["sin_seguimiento"]:
            cuerpo += f"<h2>⚪ Abiertos sin fecha de seguimiento</h2>{tabla(r['sin_seguimiento'], hoy, '')}"
        return page("Recordatorios", cuerpo, aviso, error)

    def vista_lista(self, q, aviso, error):
        hoy = self.hoy()
        datos = crm.listar(self.conn, q.get("servicio") or None, q.get("estado") or None, q.get("q") or None)
        filtros = (f'<form class="inline card"><label>Buscar<input name="q" value="{e(q.get("q", ""))}"></label>'
                   f'<label>Servicio<select name="servicio">{opciones(crm.SERVICIOS, q.get("servicio"), "Todos")}</select></label>'
                   f'<label>Estado<select name="estado">{opciones(crm.ESTADOS, q.get("estado"), "Todos")}</select></label>'
                   f'<button>Filtrar</button><a class="btn sec" href="/exportar.csv">Exportar CSV</a></form>')
        return page("Prospectos", f"<h1>Prospectos ({len(datos)})</h1>{filtros}{tabla(datos, hoy, 'Sin resultados.')}",
                    aviso, error)

    def vista_nuevo(self, v, error=""):
        c = lambda k: e(v.get(k, ""))   # noqa: E731
        cuerpo = f"""<h1>Nuevo prospecto</h1><form method="post" action="/prospectos" class="card">
<div class="grid">
<label>Nombre *<input name="nombre" value="{c('nombre')}" required></label>
<label>Empresa<input name="empresa" value="{c('empresa')}"></label>
<label>Teléfono / WhatsApp<input name="telefono" value="{c('telefono')}"></label>
<label>Correo<input type="email" name="email" value="{c('email')}"></label>
<label>Servicio solicitado *<select name="servicio" required>{opciones(crm.SERVICIOS, v.get('servicio'))}</select></label>
<label>Origen<select name="origen">{opciones(crm.ORIGENES, v.get('origen'))}</select></label>
<label>Valor estimado (S/)<input type="number" min="0" step="any" name="valor_estimado" value="{c('valor_estimado')}"></label>
<label>Primer seguimiento<input type="date" name="proximo_seguimiento" value="{c('proximo_seguimiento')}"></label>
</div><label style="margin-top:10px">Notas<textarea name="notas" rows="3">{c('notas')}</textarea></label>
<p class="muted">Si no indica fecha, el primer seguimiento se programa para mañana. Se requiere teléfono o correo.</p>
<button>Registrar prospecto</button></form>"""
        return page("Nuevo prospecto", cuerpo, error=error)

    def vista_detalle(self, pid, aviso, error):
        hoy = self.hoy()
        p = crm.consultar(self.conn, pid, hoy)
        cerrado = p["estado"] in crm.ESTADOS_CERRADOS
        cab = f"""<h1>{e(p['nombre'])} <span class="muted">· {e(p['empresa'] or '')}</span></h1>
<div class="card"><div class="grid">
<div><b>Estado</b><br>{tag_estado(p['estado'])}</div><div><b>Servicio</b><br>{e(p['servicio'])}</div>
<div><b>Valor estimado</b><br>{money(p['valor_estimado'])}</div><div><b>Origen</b><br>{e(p['origen'] or '-')}</div>
<div><b>Teléfono</b><br>{e(p['telefono'] or '-')}</div><div><b>Correo</b><br>{e(p['email'] or '-')}</div>
<div><b>Registrado</b><br>{e(p['creado'])} ({p['dias_en_embudo']} días)</div>
<div><b>Último contacto</b><br>{e(p['ultimo_contacto'])} ({p['dias_sin_contacto']} d) · {p['total_contactos']} contactos</div>
<div><b>Próximo seguimiento</b><br>{fecha_txt(p['proximo_seguimiento'], hoy)}</div>
<div><b>Situación</b><br>{e(p['situacion'])}</div></div>
{('<p><b>Notas:</b> ' + e(p['notas']) + '</p>') if p['notas'] else ''}
{('<p><b>Motivo de pérdida:</b> ' + e(p['motivo_perdida']) + '</p>') if p['motivo_perdida'] else ''}</div>"""
        acciones = ""
        if not cerrado:
            acciones = f"""<h2>Registrar contacto realizado</h2>
<form method="post" action="/prospectos/{pid}/contacto" class="card inline">
<label>Fecha<input type="date" name="fecha" value="{hoy}" max="{hoy}"></label>
<label>Medio<select name="medio">{opciones(crm.MEDIOS)}</select></label>
<label style="flex:1;min-width:220px">Resumen *<input name="resumen" required></label>
<label>Nuevo estado<select name="nuevo_estado">{opciones([s for s in crm.ESTADOS if s != 'Perdido'], None, '(mantener)')}</select></label>
<label>Próx. seguimiento<input type="date" name="proximo_seguimiento"></label>
<button>Guardar contacto</button></form>
<p class="muted">Si no elige fecha, se programa automáticamente según el estado (2–3 días).</p>
<div style="display:flex;gap:12px;flex-wrap:wrap">
<form method="post" action="/prospectos/{pid}/reprogramar" class="card inline">
<label>Reprogramar seguimiento<input type="date" name="fecha" min="{hoy}" required></label><button class="sec">Reprogramar</button></form>
<form method="post" action="/prospectos/{pid}/estado" class="card inline">
<input type="hidden" name="estado" value="Perdido"><label>Marcar como perdido — motivo<input name="motivo" required></label>
<button class="sec">Marcar perdido</button></form></div>"""
        else:
            acciones = f"""<form method="post" action="/prospectos/{pid}/estado" class="card inline">
<input type="hidden" name="estado" value="Contactado"><button class="sec">Reabrir oportunidad</button></form>"""
        cont = "".join(f"<tr><td>{e(c['fecha'])}</td><td>{e(c['medio'])}</td><td>{e(c['resumen'])}</td>"
                       f"<td>{e(c['proximo_seguimiento'] or '—')}</td></tr>" for c in p["contactos"]) \
            or '<tr><td colspan="4" class="muted">Aún sin contactos.</td></tr>'
        hist = "".join(f"<tr><td>{e(h['fecha'])}</td><td>{e(h['estado_anterior'] or '—')} → <b>{e(h['estado_nuevo'])}</b></td>"
                       f"<td>{e(h['nota'] or '')}</td></tr>" for h in p["historial"])
        return page(p["nombre"], cab + acciones +
                    f"<h2>Historial de contactos</h2><table><tr><th>Fecha</th><th>Medio</th><th>Resumen</th><th>Siguiente</th></tr>{cont}</table>"
                    f"<h2>Historial de estados</h2><table><tr><th>Fecha</th><th>Cambio</th><th>Nota</th></tr>{hist}</table>",
                    aviso, error)

    def vista_embudo(self):
        res = crm.resumen_embudo(self.conn)
        filas = "".join(f"<tr><td>{tag_estado(s)}</td><td>{d['cantidad']}</td><td>{money(d['valor'])}</td></tr>"
                        for s, d in res["por_estado"].items())
        serv = "".join(f"<tr><td>{e(s)}</td><td>{n}</td></tr>" for s, n in res["por_servicio"].items())
        tasa = f"{res['tasa_cierre']}%" if res["tasa_cierre"] is not None else "—"
        return page("Embudo", f"<h1>Embudo comercial</h1><p>Tasa de cierre (ganados / cerrados): <b>{tasa}</b></p>"
                    f"<table><tr><th>Estado</th><th>Oportunidades</th><th>Valor estimado</th></tr>{filas}</table>"
                    f"<h2>Por tipo de servicio</h2><table><tr><th>Servicio</th><th>Prospectos</th></tr>{serv}</table>")

    def exportar(self):
        buf = io.StringIO()
        w = csv.writer(buf)
        w.writerow(["id", "nombre", "empresa", "telefono", "email", "servicio", "origen",
                    "valor_estimado", "estado", "proximo_seguimiento", "creado"])
        for p in crm.listar(self.conn):
            w.writerow([p[k] for k in ("id", "nombre", "empresa", "telefono", "email", "servicio",
                                       "origen", "valor_estimado", "estado", "proximo_seguimiento", "creado")])
        self.enviar("﻿" + buf.getvalue(), tipo="text/csv; charset=utf-8",
                    extra={"Content-Disposition": "attachment; filename=prospectos.csv"})


def crear_servidor(conn, puerto=8000, host="127.0.0.1"):
    handler = type("Handler", (App,), {"conn": conn})
    return ThreadingHTTPServer((host, puerto), handler)


if __name__ == "__main__":
    ap = argparse.ArgumentParser()
    ap.add_argument("--db", default="interkambio.db")
    ap.add_argument("--puerto", type=int, default=8000)
    ap.add_argument("--demo", action="store_true", help="cargar datos de ejemplo si la BD está vacía")
    a = ap.parse_args()
    conn = crm.conectar(a.db, multihilo=True)
    if a.demo and not conn.execute("SELECT COUNT(*) FROM prospectos").fetchone()[0]:
        import seed
        seed.cargar(conn)
        print("Datos de ejemplo cargados.")
    print(f"Sistema en http://127.0.0.1:{a.puerto}  (Ctrl+C para salir)")
    try:
        crear_servidor(conn, a.puerto).serve_forever()
    except KeyboardInterrupt:
        pass

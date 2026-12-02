"""Lógica de negocio del seguimiento comercial de Interkambio.

Funciones principales:
  - crear_prospecto      -> registrar nuevos prospectos
  - SERVICIOS            -> clasificación por tipo de servicio solicitado
  - registrar_contacto   -> registrar contactos realizados y fecha del próximo seguimiento
  - recordatorios        -> vencidos / hoy / próximos / sin seguimiento
  - consultar            -> estado e historial de una oportunidad
Todas las funciones reciben `hoy` (date) para poder probarlas con fechas fijas.
"""
import re
import sqlite3
from datetime import date, datetime, timedelta

SERVICIOS = [
    "Diseño web",
    "Tienda virtual",
    "Catálogo con WhatsApp",
    "Aplicación web a medida",
    "Marketing digital",
    "Posicionamiento SEO",
    "Correos corporativos",
]
ORIGENES = ["WhatsApp", "Formulario web", "Llamada", "Correo", "Redes sociales", "Referido", "Otro"]
MEDIOS = ["WhatsApp", "Llamada", "Correo", "Reunión", "Videollamada"]

# Embudo comercial
ESTADOS = ["Nuevo", "Contactado", "Cotización enviada", "Negociación", "Ganado", "Perdido"]
ESTADOS_ABIERTOS = ["Nuevo", "Contactado", "Cotización enviada", "Negociación"]
ESTADOS_CERRADOS = ["Ganado", "Perdido"]

# Días por defecto hasta el próximo seguimiento si el usuario no indica fecha
DIAS_PRIMER_CONTACTO = 1
DIAS_SEGUIMIENTO = {"Contactado": 3, "Cotización enviada": 2, "Negociación": 2, "Nuevo": 1}
# Una oportunidad abierta sin contacto en más de N días se marca "estancada"
DIAS_ESTANCADO = 7

SCHEMA = """
CREATE TABLE IF NOT EXISTS prospectos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL,
    empresa TEXT,
    telefono TEXT,
    email TEXT,
    servicio TEXT NOT NULL,
    origen TEXT,
    valor_estimado REAL DEFAULT 0,
    estado TEXT NOT NULL DEFAULT 'Nuevo',
    notas TEXT,
    proximo_seguimiento TEXT,          -- ISO yyyy-mm-dd, NULL si está cerrado
    motivo_perdida TEXT,
    creado TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS contactos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    prospecto_id INTEGER NOT NULL REFERENCES prospectos(id) ON DELETE CASCADE,
    fecha TEXT NOT NULL,
    medio TEXT NOT NULL,
    resumen TEXT NOT NULL,
    proximo_seguimiento TEXT
);
CREATE TABLE IF NOT EXISTS historial_estado (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    prospecto_id INTEGER NOT NULL REFERENCES prospectos(id) ON DELETE CASCADE,
    fecha TEXT NOT NULL,
    estado_anterior TEXT,
    estado_nuevo TEXT NOT NULL,
    nota TEXT
);
CREATE INDEX IF NOT EXISTS ix_prosp_seg ON prospectos(proximo_seguimiento);
CREATE INDEX IF NOT EXISTS ix_cont_prosp ON contactos(prospecto_id, fecha);
"""


# ---------------------------------------------------------------- utilidades
def conectar(ruta="interkambio.db", multihilo=False):
    conn = sqlite3.connect(ruta, check_same_thread=not multihilo)
    conn.row_factory = sqlite3.Row
    conn.execute("PRAGMA foreign_keys = ON")
    conn.executescript(SCHEMA)
    return conn


def _fecha(valor, nombre="fecha"):
    """Acepta date o 'yyyy-mm-dd' y devuelve date."""
    if isinstance(valor, datetime):
        return valor.date()
    if isinstance(valor, date):
        return valor
    try:
        return datetime.strptime(str(valor).strip(), "%Y-%m-%d").date()
    except ValueError:
        raise ValueError(f"{nombre} inválida: '{valor}' (use AAAA-MM-DD)")


def _tel(t):
    return re.sub(r"\D", "", t or "")[-9:]  # últimos 9 dígitos (formato Perú)


def _requerir(conn, pid):
    fila = conn.execute("SELECT * FROM prospectos WHERE id=?", (pid,)).fetchone()
    if not fila:
        raise ValueError(f"No existe el prospecto #{pid}")
    return fila


# ---------------------------------------------------------------- 1. registrar
def crear_prospecto(conn, nombre, servicio, empresa="", telefono="", email="",
                    origen="Otro", valor_estimado=0, notas="",
                    proximo_seguimiento=None, hoy=None):
    hoy = _fecha(hoy or date.today())
    nombre = (nombre or "").strip()
    if not nombre:
        raise ValueError("El nombre es obligatorio")
    if servicio not in SERVICIOS:
        raise ValueError(f"Servicio no válido: '{servicio}'")
    if not (telefono or email):
        raise ValueError("Debe indicar al menos un teléfono o un correo")
    if email and not re.match(r"^[^@\s]+@[^@\s]+\.[^@\s]+$", email.strip()):
        raise ValueError(f"Correo inválido: '{email}'")
    try:
        valor = float(valor_estimado or 0)
    except ValueError:
        raise ValueError("El valor estimado debe ser numérico")
    if valor < 0:
        raise ValueError("El valor estimado no puede ser negativo")

    # Duplicados por correo o teléfono
    for f in conn.execute("SELECT id, nombre, email, telefono FROM prospectos"):
        if email and f["email"] and f["email"].lower() == email.strip().lower():
            raise ValueError(f"Ya existe un prospecto con ese correo (#{f['id']} {f['nombre']})")
        if _tel(telefono) and _tel(telefono) == _tel(f["telefono"]):
            raise ValueError(f"Ya existe un prospecto con ese teléfono (#{f['id']} {f['nombre']})")

    seg = _fecha(proximo_seguimiento, "fecha de seguimiento") if proximo_seguimiento \
        else hoy + timedelta(days=DIAS_PRIMER_CONTACTO)
    if seg < hoy:
        raise ValueError("La fecha de seguimiento no puede ser anterior a hoy")

    cur = conn.execute(
        """INSERT INTO prospectos(nombre, empresa, telefono, email, servicio, origen,
                                  valor_estimado, estado, notas, proximo_seguimiento, creado)
           VALUES (?,?,?,?,?,?,?, 'Nuevo', ?,?,?)""",
        (nombre, empresa.strip(), telefono.strip(), (email or "").strip(), servicio,
         origen, valor, notas.strip(), seg.isoformat(), hoy.isoformat()))
    pid = cur.lastrowid
    conn.execute("INSERT INTO historial_estado(prospecto_id, fecha, estado_anterior, estado_nuevo, nota)"
                 " VALUES (?,?,NULL,'Nuevo','Prospecto registrado')", (pid, hoy.isoformat()))
    conn.commit()
    return pid


# ---------------------------------------------------------------- 2. contactos
def registrar_contacto(conn, pid, medio, resumen, proximo_seguimiento=None,
                       nuevo_estado=None, fecha=None, hoy=None):
    """Registra un contacto realizado y programa el siguiente seguimiento."""
    hoy = _fecha(hoy or date.today())
    p = _requerir(conn, pid)
    if p["estado"] in ESTADOS_CERRADOS:
        raise ValueError(f"La oportunidad #{pid} ya está cerrada ({p['estado']})")
    if medio not in MEDIOS:
        raise ValueError(f"Medio no válido: '{medio}'")
    if not (resumen or "").strip():
        raise ValueError("El resumen del contacto es obligatorio")
    f = _fecha(fecha or hoy)
    if f > hoy:
        raise ValueError("La fecha del contacto no puede ser futura")

    estado = nuevo_estado or p["estado"]
    if estado not in ESTADOS:
        raise ValueError(f"Estado no válido: '{estado}'")
    if estado == "Nuevo":                      # ya hubo contacto
        estado = "Contactado"
    if estado == "Perdido":
        raise ValueError("Para marcar como Perdido use cambiar_estado (requiere motivo)")

    if estado == "Ganado":
        seg = None
    elif proximo_seguimiento:
        seg = _fecha(proximo_seguimiento, "fecha de seguimiento")
        if seg <= f:
            raise ValueError("El próximo seguimiento debe ser posterior a la fecha del contacto")
    else:
        seg = f + timedelta(days=DIAS_SEGUIMIENTO.get(estado, 3))

    conn.execute("INSERT INTO contactos(prospecto_id, fecha, medio, resumen, proximo_seguimiento)"
                 " VALUES (?,?,?,?,?)",
                 (pid, f.isoformat(), medio, resumen.strip(), seg.isoformat() if seg else None))
    if estado != p["estado"]:
        conn.execute("INSERT INTO historial_estado(prospecto_id, fecha, estado_anterior, estado_nuevo, nota)"
                     " VALUES (?,?,?,?,?)", (pid, hoy.isoformat(), p["estado"], estado, "Tras contacto"))
    conn.execute("UPDATE prospectos SET estado=?, proximo_seguimiento=? WHERE id=?",
                 (estado, seg.isoformat() if seg else None, pid))
    conn.commit()
    return seg


def cambiar_estado(conn, pid, nuevo_estado, motivo="", hoy=None):
    hoy = _fecha(hoy or date.today())
    p = _requerir(conn, pid)
    if nuevo_estado not in ESTADOS:
        raise ValueError(f"Estado no válido: '{nuevo_estado}'")
    if nuevo_estado == p["estado"]:
        return
    if nuevo_estado == "Perdido" and not (motivo or "").strip():
        raise ValueError("Indique el motivo de la pérdida")
    seg = p["proximo_seguimiento"]
    if nuevo_estado in ESTADOS_CERRADOS:
        seg = None
    elif p["estado"] in ESTADOS_CERRADOS:          # reabrir
        seg = (hoy + timedelta(days=DIAS_SEGUIMIENTO.get(nuevo_estado, 3))).isoformat()
    conn.execute("UPDATE prospectos SET estado=?, proximo_seguimiento=?, motivo_perdida=? WHERE id=?",
                 (nuevo_estado, seg, motivo.strip() if nuevo_estado == "Perdido" else None, pid))
    conn.execute("INSERT INTO historial_estado(prospecto_id, fecha, estado_anterior, estado_nuevo, nota)"
                 " VALUES (?,?,?,?,?)", (pid, hoy.isoformat(), p["estado"], nuevo_estado, motivo.strip()))
    conn.commit()


def reprogramar(conn, pid, fecha, hoy=None):
    hoy = _fecha(hoy or date.today())
    p = _requerir(conn, pid)
    if p["estado"] in ESTADOS_CERRADOS:
        raise ValueError("No se puede reprogramar una oportunidad cerrada")
    f = _fecha(fecha, "fecha de seguimiento")
    if f < hoy:
        raise ValueError("La fecha de seguimiento no puede ser anterior a hoy")
    conn.execute("UPDATE prospectos SET proximo_seguimiento=? WHERE id=?", (f.isoformat(), pid))
    conn.commit()


# ---------------------------------------------------------------- 3. recordatorios
def _ultimo_contacto(conn, pid):
    r = conn.execute("SELECT MAX(fecha) m FROM contactos WHERE prospecto_id=?", (pid,)).fetchone()
    return r["m"]


def recordatorios(conn, hoy=None, dias_adelante=3):
    """Agrupa las acciones pendientes. Ordenadas por fecha y luego por valor estimado."""
    hoy = _fecha(hoy or date.today())
    limite = hoy + timedelta(days=dias_adelante)
    out = {"vencidos": [], "hoy": [], "proximos": [], "sin_seguimiento": [], "estancados": []}
    filas = conn.execute(
        "SELECT * FROM prospectos WHERE estado NOT IN ('Ganado','Perdido') "
        "ORDER BY proximo_seguimiento, valor_estimado DESC").fetchall()
    for p in filas:
        d = dict(p)
        ult = _ultimo_contacto(conn, p["id"]) or p["creado"]
        d["ultimo_contacto"] = ult
        d["dias_sin_contacto"] = (hoy - _fecha(ult)).days
        if not p["proximo_seguimiento"]:
            out["sin_seguimiento"].append(d)
            continue
        seg = _fecha(p["proximo_seguimiento"])
        d["dias_retraso"] = (hoy - seg).days
        if seg < hoy:
            out["vencidos"].append(d)
        elif seg == hoy:
            out["hoy"].append(d)
        elif seg <= limite:
            out["proximos"].append(d)
        if d["dias_sin_contacto"] > DIAS_ESTANCADO:
            out["estancados"].append(d)
    return out


def mensaje_recordatorio(p, hoy=None):
    """Texto listo para enviar/pegar (por ejemplo a WhatsApp o correo interno)."""
    return (f"Seguimiento #{p['id']} · {p['nombre']}"
            f"{' (' + p['empresa'] + ')' if p['empresa'] else ''} — {p['servicio']} "
            f"[{p['estado']}] · Tel: {p['telefono'] or '-'} · Correo: {p['email'] or '-'}")


# ---------------------------------------------------------------- 4. consultas
def consultar(conn, pid, hoy=None):
    hoy = _fecha(hoy or date.today())
    p = dict(_requerir(conn, pid))
    p["contactos"] = [dict(c) for c in conn.execute(
        "SELECT * FROM contactos WHERE prospecto_id=? ORDER BY fecha DESC, id DESC", (pid,))]
    p["historial"] = [dict(h) for h in conn.execute(
        "SELECT * FROM historial_estado WHERE prospecto_id=? ORDER BY id DESC", (pid,))]
    p["total_contactos"] = len(p["contactos"])
    ult = p["contactos"][0]["fecha"] if p["contactos"] else p["creado"]
    p["ultimo_contacto"] = ult
    p["dias_sin_contacto"] = (hoy - _fecha(ult)).days
    p["dias_en_embudo"] = (hoy - _fecha(p["creado"])).days
    if p["estado"] in ESTADOS_CERRADOS:
        p["situacion"] = p["estado"]
    elif not p["proximo_seguimiento"]:
        p["situacion"] = "Sin seguimiento programado"
    else:
        dif = (_fecha(p["proximo_seguimiento"]) - hoy).days
        p["situacion"] = ("Seguimiento VENCIDO hace %d día(s)" % -dif if dif < 0
                          else "Seguimiento HOY" if dif == 0
                          else "Próximo seguimiento en %d día(s)" % dif)
    return p


def listar(conn, servicio=None, estado=None, texto=None, solo_abiertos=False):
    sql, par = "SELECT * FROM prospectos WHERE 1=1", []
    if servicio:
        sql += " AND servicio=?"; par.append(servicio)
    if estado:
        sql += " AND estado=?"; par.append(estado)
    if solo_abiertos:
        sql += " AND estado NOT IN ('Ganado','Perdido')"
    if texto:
        sql += " AND (nombre LIKE ? OR empresa LIKE ? OR email LIKE ? OR telefono LIKE ?)"
        par += [f"%{texto}%"] * 4
    sql += " ORDER BY id DESC"
    return [dict(r) for r in conn.execute(sql, par)]


def resumen_embudo(conn):
    por_estado = {e: {"cantidad": 0, "valor": 0.0} for e in ESTADOS}
    for r in conn.execute("SELECT estado, COUNT(*) c, COALESCE(SUM(valor_estimado),0) v "
                          "FROM prospectos GROUP BY estado"):
        por_estado[r["estado"]] = {"cantidad": r["c"], "valor": r["v"]}
    por_servicio = {s: 0 for s in SERVICIOS}
    for r in conn.execute("SELECT servicio, COUNT(*) c FROM prospectos GROUP BY servicio"):
        por_servicio[r["servicio"]] = r["c"]
    g, p = por_estado["Ganado"]["cantidad"], por_estado["Perdido"]["cantidad"]
    return {"por_estado": por_estado, "por_servicio": por_servicio,
            "tasa_cierre": round(100 * g / (g + p), 1) if (g + p) else None}

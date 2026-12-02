"""Carga datos de ejemplo. Las fechas son relativas a `hoy` para que siempre
haya recordatorios vencidos, de hoy y próximos.

Uso:  python seed.py [ruta_bd]
"""
import sys
from datetime import date, timedelta

import crm


def cargar(conn, hoy=None):
    hoy = hoy or date.today()
    d = lambda n: (hoy + timedelta(days=n)).isoformat()   # noqa: E731
    ids = {}

    def nuevo(clave, **kw):
        ids[clave] = crm.crear_prospecto(conn, hoy=hoy - timedelta(days=kw.pop("hace", 0)), **kw)
        return ids[clave]

    # (clave, datos, historial de contactos [(hace_dias, medio, resumen, prox_en_dias)], estado final)
    nuevo("libreria", nombre="Carla Mendoza", empresa="Librería Book Lovers", telefono="987 654 321",
          email="carla@booklovers.pe", servicio="Tienda virtual", origen="Formulario web",
          valor_estimado=4500, hace=12, proximo_seguimiento=d(0),
          notas="Quiere vender libros en inglés con pasarela de pago.")
    crm.registrar_contacto(conn, ids["libreria"], "WhatsApp", "Primer contacto, envió lista de productos.",
                           proximo_seguimiento=d(-8), fecha=d(-11), hoy=hoy)
    crm.registrar_contacto(conn, ids["libreria"], "Videollamada", "Reunión de requerimientos.",
                           proximo_seguimiento=d(-4), fecha=d(-7), nuevo_estado="Cotización enviada", hoy=hoy)
    crm.registrar_contacto(conn, ids["libreria"], "Correo", "Se reenvió cotización con 2 opciones.",
                           proximo_seguimiento=d(0), fecha=d(-3), hoy=hoy)

    nuevo("uniformes", nombre="Jorge Quispe", empresa="Uniformes Andinos SAC", telefono="+51 999 111 222",
          email="jquispe@uniformesandinos.pe", servicio="Diseño web", origen="WhatsApp",
          valor_estimado=2200, hace=10, proximo_seguimiento=d(1))
    crm.registrar_contacto(conn, ids["uniformes"], "Llamada", "Interesado en landing page corporativa.",
                           proximo_seguimiento=d(-5), fecha=d(-9), hoy=hoy)
    crm.registrar_contacto(conn, ids["uniformes"], "WhatsApp", "No respondió; se dejó mensaje.",
                           proximo_seguimiento=d(-2), fecha=d(-6), hoy=hoy)     # → VENCIDO

    nuevo("consultora", nombre="Patricia Rojas", empresa="Rojas & Asociados Contadores",
          telefono="955 333 444", email="projas@rojasasoc.pe", servicio="Posicionamiento SEO",
          origen="Referido", valor_estimado=1800, hace=6, proximo_seguimiento=d(-1))   # sin contactar y vencido

    nuevo("importadora", nombre="Luis Paredes", empresa="Chevere Imports", telefono="944 222 777",
          email="lparedes@chevereimports.pe", servicio="Catálogo con WhatsApp", origen="Redes sociales",
          valor_estimado=1500, hace=5, proximo_seguimiento=d(2))
    crm.registrar_contacto(conn, ids["importadora"], "Llamada", "Pidió demo del catálogo.",
                           proximo_seguimiento=d(2), fecha=d(-4), hoy=hoy)

    nuevo("energia", nombre="Marco Salazar", empresa="Beltec Energía", telefono="933 100 200",
          email="msalazar@beltec.pe", servicio="Aplicación web a medida", origen="Llamada",
          valor_estimado=15000, hace=20, proximo_seguimiento=d(1))
    crm.registrar_contacto(conn, ids["energia"], "Reunión", "Presentación de alcance del sistema.",
                           proximo_seguimiento=d(-10), fecha=d(-18), nuevo_estado="Cotización enviada", hoy=hoy)
    crm.registrar_contacto(conn, ids["energia"], "Videollamada", "Negociando alcance y plazos.",
                           proximo_seguimiento=d(1), fecha=d(-2), nuevo_estado="Negociación", hoy=hoy)

    nuevo("ganado", nombre="Ana Torres", empresa="Grupo IEC", telefono="922 555 666",
          email="atorres@grupoiec.pe", servicio="Diseño web", origen="Referido",
          valor_estimado=3000, hace=30, proximo_seguimiento=d(-25))
    crm.registrar_contacto(conn, ids["ganado"], "Reunión", "Aprobó la propuesta.", fecha=d(-20),
                           nuevo_estado="Ganado", hoy=hoy - timedelta(days=20))

    nuevo("perdido", nombre="Diego Vega", empresa="Vega Repuestos", telefono="911 808 909",
          email="dvega@vegarepuestos.pe", servicio="Marketing digital", origen="Formulario web",
          valor_estimado=1200, hace=25, proximo_seguimiento=d(-20))
    crm.registrar_contacto(conn, ids["perdido"], "Correo", "Envió cotización de campañas.",
                           proximo_seguimiento=d(-15), fecha=d(-22), nuevo_estado="Cotización enviada", hoy=hoy)
    crm.cambiar_estado(conn, ids["perdido"], "Perdido", motivo="Presupuesto muy bajo", hoy=hoy - timedelta(days=14))

    nuevo("correos", nombre="Rosa Delgado", empresa="Delgado Ingeniería", telefono="966 777 123",
          email="rdelgado@delgadoing.pe", servicio="Correos corporativos", origen="Llamada",
          valor_estimado=600, hace=0, proximo_seguimiento=d(0))                   # recién registrado, para hoy
    return ids


if __name__ == "__main__":
    ruta = sys.argv[1] if len(sys.argv) > 1 else "interkambio.db"
    conn = crm.conectar(ruta)
    if conn.execute("SELECT COUNT(*) FROM prospectos").fetchone()[0]:
        sys.exit(f"{ruta} ya contiene datos; use otra ruta o borre el archivo.")
    ids = cargar(conn)
    print(f"Se cargaron {len(ids)} prospectos de ejemplo en {ruta}")

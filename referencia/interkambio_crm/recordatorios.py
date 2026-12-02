"""Reporte diario de recordatorios por consola (ideal para programarlo cada mañana).

Uso:  python recordatorios.py [--db interkambio.db] [--dias 3] [--fecha AAAA-MM-DD]
En Windows: Programador de tareas; en Linux/Mac: cron, p. ej.  0 8 * * 1-5 python recordatorios.py
"""
import argparse
from datetime import date

import crm

ap = argparse.ArgumentParser()
ap.add_argument("--db", default="interkambio.db")
ap.add_argument("--dias", type=int, default=3, help="días hacia adelante para 'próximos'")
ap.add_argument("--fecha", help="simular otra fecha de hoy (AAAA-MM-DD)")
a = ap.parse_args()
hoy = crm._fecha(a.fecha) if a.fecha else date.today()

conn = crm.conectar(a.db)
r = crm.recordatorios(conn, hoy, a.dias)
print(f"=== RECORDATORIOS DE SEGUIMIENTO · {hoy:%d/%m/%Y} ===")
secciones = [("VENCIDOS", "vencidos"), ("PARA HOY", "hoy"),
             (f"PRÓXIMOS {a.dias} DÍAS", "proximos"), ("SIN FECHA DE SEGUIMIENTO", "sin_seguimiento")]
for titulo, clave in secciones:
    print(f"\n[{titulo}] ({len(r[clave])})")
    for p in r[clave]:
        extra = f" — atrasado {p['dias_retraso']} d" if clave == "vencidos" else ""
        print(f"  • {p['proximo_seguimiento'] or '----------'}  {crm.mensaje_recordatorio(p)}{extra}")

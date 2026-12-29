#!/usr/bin/env python3
"""Genera datos.json público (actuaciones + composiciones) desde Glissandoo.
La clave llega por la variable de entorno GLISSANDOO_API_KEY (secreto de GitHub).
Solo se publican título, fecha, lugar, compositor y etiquetas: nunca componentes,
asistencia, notas ni coordenadas."""
import json, os, sys, urllib.request, urllib.parse
from datetime import datetime, timedelta, timezone

API = "https://api.glissandoo.com/v1"
GROUP = "bWySUoWhN24mDIH6MpuF"
KEY = os.environ.get("GLISSANDOO_API_KEY", "").strip()
if not KEY:
    print("Falta el secreto GLISSANDOO_API_KEY"); sys.exit(1)

AUTORES = {
    "javier cebrero": "Francisco Javier Cebrero Arias",
    "javier cebrero arias": "Francisco Javier Cebrero Arias",
    "fco. javier cebrero arias": "Francisco Javier Cebrero Arias",
    "j.m. mena hervás": "José Manuel Mena Hervás",
    "ignacio j. garcía": "Ignacio García Pérez",
    "ignació j. garcía": "Ignacio García Pérez",
    "amodeo ojeda": "Antonio Amodeo Ojeda",
    "antonio amodeo": "Antonio Amodeo Ojeda",
    "raúl delgado perea": "Raúl Delgado Perera",
}
TITULOS = {"protégenos señor": "Protégenos Señor", "cerca de ti": "Cerca de ti"}

def get(path, params):
    url = API + path + "?" + urllib.parse.urlencode(params)
    req = urllib.request.Request(url, headers={"Authorization": "Bearer " + KEY, "Accept": "application/json"})
    with urllib.request.urlopen(req, timeout=30) as r:
        return json.load(r)

def paginar(path, params):
    out, cursor = [], None
    while True:
        p = dict(params, limit=100)
        if cursor: p["cursor"] = cursor
        d = get(path, p)
        data = d.get("data") or (d.get("structuredContent") or {}).get("data") or []
        out += data
        pag = d.get("pagination") or (d.get("structuredContent") or {}).get("pagination") or {}
        cursor = pag.get("nextCursor")
        if not pag.get("hasMore") or not cursor: return out

def titulo_publico(t):
    t = t.strip().title().replace("De ", "de ").replace("La ", "la ")
    for a, b in [("Benefico", "Benéfico"), ("Asi ", "Así "), ("Iglesia San José Obrero", "San José Obrero")]:
        t = t.replace(a, b)
    return t

ahora = datetime.now(timezone.utc)
eventos = paginar(f"/groups/{GROUP}/events", {
    "type": "performance",
    "startDate": ahora.strftime("%Y-%m-%dT%H:%M:%SZ"),
    "endDate": (ahora + timedelta(days=365)).strftime("%Y-%m-%dT%H:%M:%SZ"),
    "sort": "datetime", "direction": "asc",
})
actuaciones = [{
    "titulo": titulo_publico(e.get("title") or ""),
    "inicio": e.get("datetime"), "fin": e.get("datetimeEnd"),
    "lugar": (e.get("locality") or "").replace(", España", "").strip(),
} for e in eventos if not e.get("cancelledAt")]
actuaciones.sort(key=lambda x: x["inicio"] or "")

obras = paginar(f"/groups/{GROUP}/repertoire", {"sort": "title", "direction": "asc"})
composiciones = []
for o in obras:
    titulo = (o.get("title") or "").strip()
    autor = (o.get("composer") or "").strip()
    autor = AUTORES.get(autor.lower(), autor)
    composiciones.append({
        "titulo": TITULOS.get(titulo.lower(), titulo),
        "autor": autor,
        "etiquetas": o.get("tags") or [],
    })
composiciones.sort(key=lambda x: x["titulo"].lower())

datos = {"actualizado": ahora.strftime("%Y-%m-%dT%H:%M:%SZ"),
         "actuaciones": actuaciones, "composiciones": composiciones}
# Conserva las 3 publicaciones de Instagram que mantiene la vigilancia:
# regenerar agenda y repertorio nunca debe borrar ese campo.
try:
    with open("datos.json", encoding="utf-8") as f:
        instagram = json.load(f).get("instagram")
except (OSError, ValueError):
    instagram = None
if isinstance(instagram, list) and instagram:
    datos["instagram"] = instagram[:3]
with open("datos.json", "w", encoding="utf-8") as f:
    json.dump(datos, f, ensure_ascii=False, indent=1)
print(f"{len(actuaciones)} actuaciones, {len(composiciones)} composiciones")

#!/usr/bin/env python3
"""Validate a game schema against schema.v1.json plus cross-reference checks."""
import json, re, sys
from pathlib import Path
from jsonschema import Draft202012Validator

root = Path(__file__).resolve().parent.parent
schema = json.loads((root / "schemas" / "schema.v1.json").read_text(encoding="utf-8"))
Draft202012Validator.check_schema(schema)
target = sys.argv[1] if len(sys.argv) > 1 else str(root / "schemas" / "games" / "palworld.json")
doc = json.loads(Path(target).read_text(encoding="utf-8"))
errors = []

for e in sorted(Draft202012Validator(schema).iter_errors(doc), key=lambda e: list(e.path)):
    errors.append(f"SCHEMA {'/'.join(map(str, e.path))}: {e.message}")

storages = {}
for s in doc.get("storage", []):
    if s["id"] in storages: errors.append(f"DUP storage id {s['id']}")
    storages[s["id"]] = s

features = {f["id"] for f in doc.get("features", [])}
fields, ids, keys, secids, tabids = {}, [], [], [], []
for t in doc["tabs"]:
    tabids.append(t["id"])
    for sec in t["sections"]:
        secids.append(sec["id"])
        for fl in sec["fields"]:
            ids.append(fl["id"])
            fields[fl["id"]] = fl
            b = fl["binding"]
            if b["storage"] not in storages:
                errors.append(f"field {fl['id']}: unknown storage {b['storage']}")
            else:
                ad = storages[b["storage"]]["adapter"]
                need = {"palworld_ini": "key", "xml_properties": "key", "7dtd_sandbox_code": "optionId", "server_variable": None}[ad]
                if need and need not in b: errors.append(f"field {fl['id']}: adapter {ad} needs binding.{need}")
                if ad == "server_variable" and not ("variable" in b or "token" in b):
                    errors.append(f"field {fl['id']}: server_variable needs variable/token")
            keys.append((b["storage"], b.get("key"), str(b.get("optionId")) if "optionId" in b else None, b.get("variable"), b.get("token")))

def dups(xs): return sorted({x for x in xs if xs.count(x) > 1})
for name, xs in [("field id", ids), ("binding target", keys), ("section id", secids), ("tab id", tabids)]:
    d = dups(xs)
    if d: errors.append(f"DUP {name}: {d}")

def cond_fields(c):
    out = []
    if "field" in c: out.append(c["field"])
    for k in ("all", "any"):
        for sub in c.get(k, []): out += cond_fields(sub)
    return out

def check_value(fid, val, where):
    fl = fields[fid]
    t = fl["type"]; c = fl.get("constraints", {})
    if t == "toggle" and not isinstance(val, bool): errors.append(f"{where}: {fid} expects bool, got {val!r}")
    if t in ("slider", "number"):
        if isinstance(val, bool) or not isinstance(val, (int, float)): errors.append(f"{where}: {fid} expects number, got {val!r}"); return
        if t == "number" and fl["binding"].get("codec") == "integer" and not float(val).is_integer(): errors.append(f"{where}: {fid} expects integer")
        if "min" in c and val < c["min"]: errors.append(f"{where}: {fid}={val} < min {c['min']}")
        if "max" in c and val > c["max"]: errors.append(f"{where}: {fid}={val} > max {c['max']}")
    if t == "select":
        opts = [o["value"] for o in c.get("options", [])]
        if val not in opts and not c.get("allowCustom"): errors.append(f"{where}: {fid}={val!r} not in options {opts}")
    if t == "multiselect":
        opts = [o["value"] for o in c.get("options", [])]
        if not isinstance(val, list) or any(x not in opts for x in val): errors.append(f"{where}: {fid}={val!r} invalid multiselect")
    if t in ("text", "readonly") and isinstance(val, str) and "pattern" in c and not re.search(c["pattern"], val):
        errors.append(f"{where}: {fid} fails pattern")
    if t == "readonly" and where.startswith("preset"): errors.append(f"{where}: preset sets readonly field {fid}")

for fid, fl in fields.items():
    if "default" in fl and fl["default"] is not None:
        check_value(fid, fl["default"], "default")
    if "dependsOn" in fl:
        for ref in cond_fields(fl["dependsOn"]):
            if ref not in fields: errors.append(f"field {fid}: dependsOn unknown field {ref}")
            if ref == fid: errors.append(f"field {fid}: dependsOn itself")

pids = [p["id"] for p in doc.get("presets", [])]
if dups(pids): errors.append(f"DUP preset id {dups(pids)}")
if sum(1 for p in doc.get("presets", []) if p.get("isDefault")) > 1: errors.append("more than one default preset")
for p in doc.get("presets", []):
    for fid, val in p["values"].items():
        if fid not in fields: errors.append(f"preset {p['id']}: unknown field {fid}"); continue
        fl = fields[fid]
        # managedByEnv is conditional (locked only when the env var exists at runtime), so a preset
        # may list such a field; the UI skips it when it is locked. Flag only always-readonly fields.
        check_value(fid, val, f"preset {p['id']}")

def walk_wf(o):
    if isinstance(o, dict):
        if "whenFeature" in o and o["whenFeature"].lstrip("!") not in features:
            errors.append(f"unknown feature {o['whenFeature']}")
        for v in o.values(): walk_wf(v)
    elif isinstance(o, list):
        for v in o: walk_wf(v)
walk_wf(doc)

# i18n completeness
def walk_i18n(o, path=""):
    if isinstance(o, dict):
        if "en" in o and all(isinstance(v, str) for v in o.values()):
            if "pt-BR" not in o: errors.append(f"i18n missing pt-BR at {path}")
            return
        for k, v in o.items(): walk_i18n(v, f"{path}/{k}")
    elif isinstance(o, list):
        for i, v in enumerate(o): walk_i18n(v, f"{path}/{i}")
walk_i18n(doc)

print(f"{target}: {len(fields)} fields, {len(storages)} storage, {len(pids)} presets, {len(tabids)} tabs")
print("fields managedByEnv:", sum(1 for f in fields.values() if "managedByEnv" in f))
if errors:
    print(f"{len(errors)} error(s):"); [print(" -", e) for e in errors]; sys.exit(1)
print("OK: 0 schema errors, 0 cross-reference errors")

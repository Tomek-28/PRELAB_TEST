import json, re
from pathlib import Path
import yaml
from jsonschema import validate, Draft202012Validator

ROOT = Path(__file__).resolve().parents[1]
DATA = ROOT / "data"
SCHEMA = ROOT / "schema"

def load_yaml(p: Path):
    with p.open("r", encoding="utf-8") as f:
        return yaml.safe_load(f)

def load_json(p: Path):
    with p.open("r", encoding="utf-8") as f:
        return json.load(f)

def validate_json_schema(instance, schema):
    v = Draft202012Validator(schema)
    errors = sorted(v.iter_errors(instance), key=lambda e: e.path)
    if errors:
        msgs = []
        for e in errors:
            loc = "/".join([str(x) for x in e.path])
            msgs.append(f"- {loc}: {e.message}")
        raise ValueError("Schema validation failed:\n" + "\n".join(msgs))

def index_components(components_doc):
    comps = {}
    for c in components_doc.get("components", []):
        cid = c["id"]
        if cid in comps:
            raise ValueError(f"Duplicate component id: {cid}")
         
        conns = {}
        for conn in c.get("connectors", []):
            if conn["id"] in conns:
                raise ValueError(f"Duplicate connector id '{conn['id']}' in component '{cid}'")
            conns[conn["id"]] = conn
        c["_connectors_index"] = conns
        comps[cid] = c
    return comps

def parse_endpoint(s):
     
    m = re.match(r"^([a-zA-Z0-9_\-]+):([a-zA-Z0-9_\-]+)$", s)
    if not m:
        raise ValueError(f"Bad endpoint syntax: {s}")
    return m.group(1), m.group(2)

def build_compat_index(comp_rules_doc):
    idx = []
    for r in comp_rules_doc.get("rules", []):
        idx.append({
            "from_type": r["from_type"],
            "to_type": r["to_type"],
            "match": r.get("match", [])
        })
    return idx

def compatible(a_conn, b_conn, rules_idx):
    for r in rules_idx:
        if a_conn["type"] == r["from_type"] and b_conn["type"] == r["to_type"]:
             
            ok = True
            for key in r["match"]:
                if a_conn.get(key) != b_conn.get(key):
                    ok = False
                    break
            if ok: return True
         
        if a_conn["type"] == r["to_type"] and b_conn["type"] == r["from_type"]:
            ok = True
            for key in r["match"]:
                if a_conn.get(key) != b_conn.get(key):
                    ok = False
                    break
            if ok: return True
    return False

def validate_domain(components_doc, presets_doc, rules_doc):
    comps = index_components(components_doc)
    rules_idx = build_compat_index(rules_doc)

     
    for p in presets_doc.get("presets", []):
         
        for item in p.get("components", []):
            ref = item["ref"]
            if ref not in comps:
                raise ValueError(f"Preset '{p['id']}' references missing component '{ref}'")

         
        for conn in p.get("connections", []):
            from_c, from_k = parse_endpoint(conn["from"])
            to_c, to_k     = parse_endpoint(conn["to"])
            if from_c not in comps:
                raise ValueError(f"Connection 'from' component '{from_c}' not found (preset '{p['id']}')")
            if to_c not in comps:
                raise ValueError(f"Connection 'to' component '{to_c}' not found (preset '{p['id']}')")

            from_conn = comps[from_c]["_connectors_index"].get(from_k)
            to_conn   = comps[to_c]["_connectors_index"].get(to_k)
            if not from_conn:
                raise ValueError(f"Connector '{from_k}' not found in '{from_c}'")
            if not to_conn:
                raise ValueError(f"Connector '{to_k}' not found in '{to_c}'")

            if not compatible(from_conn, to_conn, rules_idx):
                raise ValueError(
                    f"Incompatible connectors: {from_c}:{from_k} ({from_conn['type']} {from_conn.get('size')}) "
                    f"-> {to_c}:{to_k} ({to_conn['type']} {to_conn.get('size')})"
                )

def run_all_validations():
    components_doc = load_yaml(DATA / "components.yaml")
    presets_doc    = load_yaml(DATA / "presets.yaml")
    rules_doc      = load_yaml(DATA / "compatibility.yaml")

    comp_schema = load_json(SCHEMA / "components.schema.json")
    pre_schema  = load_json(SCHEMA / "presets.schema.json")

     
    validate_json_schema(components_doc, comp_schema)
    validate_json_schema(presets_doc, pre_schema)

     
    validate_domain(components_doc, presets_doc, rules_doc)

    return "OK"

if __name__ == "__main__":
    print(run_all_validations())

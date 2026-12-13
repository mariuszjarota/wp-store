#!/usr/bin/env python3
"""Classify WordPress Plugin Check findings against a reviewed baseline.

Usage: classify.py <plugin-check.json> <baseline.json>

Every ERROR must match a baseline entry (same code and file, at most "max"
occurrences). Anything else is a new finding and fails the job. Baseline entries
that no longer match are reported so the baseline does not rot.
"""
import json
import sys


def load_results(path):
    """Return (file, parsed-json) segments; the CLI prints a "FILE: <path>" header before each block."""
    text = open(path, encoding="utf-8").read()
    segments = []
    current = None
    chunk = []
    for line in text.splitlines():
        if line.startswith("FILE: "):
            segments.append((current, "\n".join(chunk)))
            current, chunk = line[len("FILE: "):].strip(), []
        else:
            chunk.append(line)
    segments.append((current, "\n".join(chunk)))
    results = []
    for file, body in segments:
        positions = [i for i in (body.find("["), body.find("{")) if i >= 0]
        if not positions:
            continue
        data, _ = json.JSONDecoder().raw_decode(body[min(positions):])
        results.append((file, data))
    return results


def findings(node, current_file=None):
    """Yield (file, finding) pairs from any of the JSON shapes the CLI emits."""
    if isinstance(node, dict):
        if "code" in node and ("type" in node or "message" in node):
            yield node.get("file", current_file), node
            return
        for key, value in node.items():
            yield from findings(value, key if isinstance(key, str) and "." in key else current_file)
    elif isinstance(node, list):
        for value in node:
            yield from findings(value, current_file)


def normalize(path):
    if not path:
        return ""
    path = str(path).replace("\\", "/")
    marker = "wp-content/plugins/wp-store/"
    return path.split(marker, 1)[1] if marker in path else path.lstrip("./")


def main():
    results_path, baseline_path = sys.argv[1], sys.argv[2]
    baseline = json.load(open(baseline_path, encoding="utf-8"))
    allowed = {(entry["code"], entry["file"]): entry for entry in baseline}
    seen = {}
    new = []
    warnings = 0
    items = []
    for block_file, data in load_results(results_path):
        items.extend(findings(data, block_file))
    for file, item in items:
        if str(item.get("type", "")).upper() != "ERROR":
            warnings += 1
            continue
        key = (item.get("code", ""), normalize(file))
        if not key[1]:
            print("::error::Plugin Check finding without a file name; cannot classify: %s" % json.dumps(item))
            new.append(item)
            continue
        entry = allowed.get(key)
        seen[key] = seen.get(key, 0) + 1
        if entry is None or seen[key] > int(entry.get("max", 1)):
            new.append(item)
            print("::error file=%s,line=%s::NEW Plugin Check error %s: %s" % (key[1], item.get("line", 1), key[0], item.get("message", "")))
        else:
            print("ACCEPTED BASELINE %s %s:%s - %s" % (key[0], key[1], item.get("line", "?"), entry["reason"]))
    for key in allowed:
        if key not in seen:
            print("::notice::Baseline entry no longer reported, remove it: %s %s" % key)
    print("Plugin Check: %d accepted baseline, %d new error(s), %d warning(s)." % (sum(seen.values()) - len([n for n in new if n.get('code')]) , len(new), warnings))
    return 1 if new else 0


if __name__ == "__main__":
    sys.exit(main())

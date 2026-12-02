"""Build reproducible SQL from the pinned upstream CSV files; never connects to a database."""

import argparse
import csv
import gzip
import hashlib
import json
from pathlib import Path

VERSION = "2023-06-30-v1"
COMMIT = "c49d495b40ac73eb1a66f6eeae5f8fd10696f035"
FILES = [
    ("provinces", None, 2),
    ("cities", "provinceCode", 4),
    ("areas", "cityCode", 6),
    ("streets", "areaCode", 9),
    ("villages", "streetCode", 12),
]
EXPECTED = [31, 342, 2978, 41352, 620573]


def quote(value):
    return "'" + value.replace("\\", "\\\\").replace("'", "''") + "'"


def build(source, destination):
    rows, known, parents, counts, hashes = [], set(), set(), {}, {}
    for level, (name, parent_field, length) in enumerate(FILES, 1):
        file = source / f"{name}.csv"
        hashes[file.name] = hashlib.sha256(file.read_bytes()).hexdigest()
        count = 0
        with file.open(encoding="utf-8", newline="") as stream:
            for row in csv.DictReader(stream):
                code, title = row["code"], row["name"]
                parent = row[parent_field] if parent_field else ""
                if not code.isascii() or not code.isdigit() or len(code) != length:
                    raise ValueError(f"Invalid code: {code}")
                if code in known or not title or len(title) > 80 or (parent and parent not in known):
                    raise ValueError(f"Invalid hierarchy, duplicate or title: {row}")
                rows.append((code, parent, title, level))
                known.add(code)
                parents.add(parent)
                count += 1
        if count != EXPECTED[level - 1]:
            raise ValueError(f"Incomplete {name}: expected {EXPECTED[level - 1]}, got {count}")
        counts[name] = count
    destination.mkdir(parents=True, exist_ok=True)
    output = destination / "regions-2023.sql.gz"
    columns = "`code`,`parent_code`,`name`,`level`,`has_children`,`data_version`,`created_at`,`updated_at`,`is_on`"
    # Fixed milliseconds record the source data date, independent of build time.
    stamp = 1688054400000
    with output.open("wb") as raw:
        with gzip.GzipFile(filename="", fileobj=raw, mode="wb", mtime=0) as compressed:
            for start in range(0, len(rows), 500):
                values = []
                for code, parent, title, level in rows[start:start + 500]:
                    values.append(f"({quote(code)},{quote(parent)},{quote(title)},{level},{int(code in parents)},{quote(VERSION)},{stamp},{stamp},1)")
                statement = f"INSERT INTO `address_regions` ({columns}) VALUES " + ",".join(values) + ";\n"
                compressed.write(statement.encode("utf-8"))
    manifest = {
        "version": VERSION,
        "source": "https://github.com/modood/Administrative-divisions-of-China",
        "commit": COMMIT,
        "license": "WTFPL-2.0",
        "scope": "31 mainland provincial-level areas; no Hong Kong, Macao or Taiwan coverage",
        "counts": counts,
        "total": len(rows),
        "source_sha256": hashes,
        "sql_gzip_sha256": hashlib.sha256(output.read_bytes()).hexdigest(),
    }
    (destination / "regions-2023.manifest.json").write_text(json.dumps(manifest, ensure_ascii=False, indent=4) + "\n", encoding="utf-8")
    print(json.dumps({"total": len(rows), "counts": counts, "gzip_bytes": output.stat().st_size}))


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("source", type=Path, help="Directory containing the five pinned upstream CSV files")
    parser.add_argument("destination", type=Path, help="Output SQL directory")
    args = parser.parse_args()
    build(args.source, args.destination)

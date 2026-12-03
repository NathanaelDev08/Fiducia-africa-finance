#!/usr/bin/env python3
"""Convertit un .env (valeurs quotées, $ échappés pour Compose) en KEY=VALUE brut.

Usage : python3 deploy/env-to-raw.py .env.production > /tmp/env.raw
Destiné à `docker run --env-file`, qui ne retire pas les guillemets.
"""
import sys

path = sys.argv[1] if len(sys.argv) > 1 else ".env.production"

with open(path, encoding="utf-8", errors="replace") as handle:
    for raw in handle:
        line = raw.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue

        key, value = line.split("=", 1)
        key, value = key.strip(), value.strip()

        if len(value) >= 2 and (
            (value[0] == '"' and value.endswith('"'))
            or (value[0] == "'" and value.endswith("'"))
        ):
            quote, value = value[0], value[1:-1]
            if quote == '"':
                out, i = [], 0
                while i < len(value):
                    if value[i] == "\\" and i + 1 < len(value) and value[i + 1] in '\\"':
                        out.append(value[i + 1])
                        i += 2
                    else:
                        out.append(value[i])
                        i += 1
                value = "".join(out)
            while "$$" in value:
                value = value.replace("$$", "$")

        print(f"{key}={value}")

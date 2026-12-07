import json, subprocess, sys

hook, cases_path = sys.argv[1], sys.argv[2]
cases = json.load(open(cases_path))
bad = 0
for expected, command in cases:
    p = subprocess.run([sys.executable, "-I", hook], input=json.dumps({"tool_name": "Bash", "tool_input": {"command": command}}),
                       capture_output=True, text=True)
    if p.returncode == 2:
        got = "block"
    elif p.returncode == 0 and '"ask"' in p.stdout:
        got = "ask"
    elif p.returncode == 0 and p.stdout.strip() == "":
        got = "allow"
    else:
        got = f"other(rc={p.returncode})"
    ok = got == expected
    bad += not ok
    print(f"{'OK ' if ok else 'BAD'} expected={expected:5} got={got:5} case#{cases.index([expected, command]) + 1}")
print(f"{len(cases) - bad} of {len(cases)} as expected")
sys.exit(1 if bad else 0)

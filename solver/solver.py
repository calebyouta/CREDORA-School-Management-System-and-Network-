#!/usr/bin/env python3
"""
CREDORA timetable solver service — Google OR-Tools CP-SAT (SRS 12.1, SMS-FR-031..035).

PHP builds the problem (app/core/solver.php::tt_build_problem) and POSTs it here:
    POST /solve   Authorization: Bearer <solver.token>
    {"problem": {...}, "time_limit": 20}
Response: {"status": "ok"|"infeasible", "entries": [...], "unplaced": [...], "diagnostics": [...], "stats": {...}}

Hard constraints are never broken. If not every lesson can be placed, the model maximises the
number of placed lessons (slack variables) and reports the rest as unplaced, with diagnostics.

Run:  pip install ortools
      EDV_SOLVER_TOKEN=... python3 solver/solver.py --port 8765
Test: python3 solver/solver.py --file problem.json
"""
import argparse
import json
import math
import os
import sys
import time
from collections import defaultdict
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

from ortools.sat.python import cp_model


def solve(problem: dict, time_limit: int = 20) -> dict:
    t0 = time.time()
    days = problem["days"]
    periods = problem["periods"]
    n_p = len(periods)
    adjacent = {int(k): v for k, v in (problem.get("adjacent") or {}).items()} if isinstance(problem.get("adjacent"), dict) else {i: v for i, v in enumerate(problem.get("adjacent") or [])}
    teachers = problem["teachers"]
    rooms = problem["rooms"]
    classes = {c["id"]: c for c in problem["classes"]}
    lessons = problem["lessons"]
    locked = problem.get("locked", [])
    prefs = problem.get("prefs", [])
    n_days = len(days)

    morning_cut = sum(1 for p in periods if p["start"] < "12:00:00")
    prefer_morning = {int(p["params"].get("subject_id", 0)): max(1, int(p.get("weight", 1))) for p in prefs if p["kind"] == "subject_morning"}
    rooms_by_type = defaultdict(list)
    for r in rooms:
        rooms_by_type[r["type"]].append(r)

    unavailable = defaultdict(set)
    for tid, t in teachers.items():
        for d, pi in t.get("unavailable", []):
            unavailable[int(tid)].add((int(d), int(pi)))

    # Locked entries occupy slots up front (SMS-FR-035)
    class_locked, teacher_locked, locked_count = set(), set(), defaultdict(int)
    room_type_locked = defaultdict(int)
    for l in locked:
        class_locked.add((l["class"], l["day"], l["pi"]))
        if l.get("teacher"):
            teacher_locked.add((l["teacher"], l["day"], l["pi"]))
        locked_count[(l["class"], l["subject"])] += 1

    m = cp_model.CpModel()
    y = {}  # y[li, d, p] lesson li occupies slot
    z = {}  # z[li, d, p] a double period starts at p
    slack = {}
    penalties = []

    for li, l in enumerate(lessons):
        need = l["ppw"] - locked_count[(l["class"], l["subject"])]
        doubles = min(l["doubles"], max(0, need) // 2)
        tid = l["teacher"]
        for d in days:
            for p in range(n_p):
                v = m.NewBoolVar(f"y{li}_{d}_{p}")
                y[li, d, p] = v
                if (d, p) in unavailable[tid] or (l["class"], d, p) in class_locked or (tid, d, p) in teacher_locked:
                    m.Add(v == 0)
            for p in range(n_p - 1):
                if adjacent.get(p):
                    zv = m.NewBoolVar(f"z{li}_{d}_{p}")
                    z[li, d, p] = zv
                    m.AddImplication(zv, y[li, d, p])
                    m.AddImplication(zv, y[li, d, p + 1])
        s = m.NewIntVar(0, max(0, need), f"slack{li}")
        slack[li] = s
        m.Add(sum(y[li, d, p] for d in days for p in range(n_p)) + s == max(0, need))
        dz = [z[li, d, p] for d in days for p in range(n_p - 1) if (li, d, p) in z]
        if doubles and dz:
            m.Add(sum(dz) <= doubles)
            # Prefer honouring the requested doubles (soft if slack is needed, hard otherwise)
            missing = m.NewIntVar(0, doubles, f"dmiss{li}")
            m.Add(sum(dz) + missing == doubles)
            penalties.append(missing * 50)
        # No overlapping double starts within one day
        for d in days:
            for p in range(n_p - 2):
                if (li, d, p) in z and (li, d, p + 1) in z:
                    m.Add(z[li, d, p] + z[li, d, p + 1] <= 1)
        # Spread across the week: at most max_per_day periods a day
        max_per_day = max(2, math.ceil(l["ppw"] / max(1, n_days)))
        for d in days:
            m.Add(sum(y[li, d, p] for p in range(n_p)) <= max_per_day)
            # Soft: avoid 2 singles of the same subject on one day unless it is a double
            two = m.NewBoolVar(f"two{li}_{d}")
            m.Add(sum(y[li, d, p] for p in range(n_p)) >= 2).OnlyEnforceIf(two)
            m.Add(sum(y[li, d, p] for p in range(n_p)) <= 1).OnlyEnforceIf(two.Not())
            penalties.append(two * 5)
        if l["subject"] in prefer_morning:
            for d in days:
                for p in range(morning_cut, n_p):
                    penalties.append(y[li, d, p] * (2 * prefer_morning[l["subject"]]))

    by_class, by_teacher, by_type = defaultdict(list), defaultdict(list), defaultdict(list)
    for li, l in enumerate(lessons):
        by_class[l["class"]].append(li)
        by_teacher[l["teacher"]].append(li)
        rt = l.get("room_type", "classroom")
        if rt != "classroom" and rooms_by_type.get(rt):
            by_type[rt].append(li)
    for d in days:
        for p in range(n_p):
            for c, lis in by_class.items():
                m.Add(sum(y[li, d, p] for li in lis) <= 1)
            for t, lis in by_teacher.items():
                m.Add(sum(y[li, d, p] for li in lis) <= 1)
            for rt, lis in by_type.items():
                m.Add(sum(y[li, d, p] for li in lis) <= len(rooms_by_type[rt]))
    for t, lis in by_teacher.items():
        max_day = int(teachers.get(str(t), teachers.get(t, {})).get("max_day", 6))
        for d in days:
            m.Add(sum(y[li, d, p] for li in lis for p in range(n_p)) <= max_day)

    m.Minimize(sum(slack.values()) * 1000 + sum(penalties))
    solver = cp_model.CpSolver()
    solver.parameters.max_time_in_seconds = float(time_limit)
    solver.parameters.num_workers = 8
    status = solver.Solve(m)
    diagnostics, unplaced, entries = [], [], []
    if status not in (cp_model.OPTIMAL, cp_model.FEASIBLE):
        return {"status": "infeasible", "entries": [], "unplaced": [l["label"] for l in lessons],
                "diagnostics": [{"level": "error", "msg": "The solver found no assignment within the time limit."}],
                "stats": {"engine": "ortools-cp-sat", "seconds": round(time.time() - t0, 3), "solver_status": solver.StatusName(status)}}

    # Locked entries are returned unchanged
    for l in locked:
        entries.append({**l, "locked": True})
    room_busy = defaultdict(set)
    for l in locked:
        if l.get("room"):
            room_busy[l["room"]].add((l["day"], l["pi"]))
    for li, l in enumerate(lessons):
        sv = solver.Value(slack[li])
        if sv:
            unplaced.extend([l["label"]] * sv)
            diagnostics.append({"level": "error", "msg": f"Could not place {sv} period(s) of {l['label']} without breaking a hard rule."})
        rt = l.get("room_type", "classroom")
        home = classes.get(l["class"], {}).get("home_room")
        for d in days:
            for p in range(n_p):
                if solver.Value(y[li, d, p]):
                    room = None
                    if rt == "classroom" and home:
                        room = home
                    elif rooms_by_type.get(rt):
                        for r in rooms_by_type[rt]:
                            if (d, p) not in room_busy[r["id"]]:
                                room = r["id"]
                                break
                    if room:
                        room_busy[room].add((d, p))
                    entries.append({"class": l["class"], "subject": l["subject"], "teacher": l["teacher"], "room": room, "day": d, "pi": p, "locked": False})
    # Soft score: teacher gaps
    gaps = 0
    tb = defaultdict(lambda: defaultdict(list))
    for e in entries:
        if e.get("teacher"):
            tb[e["teacher"]][e["day"]].append(e["pi"])
    for t in tb.values():
        for ps in t.values():
            if len(ps) > 1:
                gaps += (max(ps) - min(ps) + 1) - len(ps)
    return {"status": "ok" if not unplaced else "infeasible", "entries": entries, "unplaced": unplaced, "diagnostics": diagnostics,
            "stats": {"engine": "ortools-cp-sat", "units": len(lessons), "teacher_gaps": gaps, "objective": solver.ObjectiveValue(),
                      "solver_status": solver.StatusName(status), "seconds": round(time.time() - t0, 3)}}


class Handler(BaseHTTPRequestHandler):
    token = ""

    def _send(self, code: int, payload: dict):
        body = json.dumps(payload).encode()
        self.send_response(code)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def do_GET(self):
        if self.path == "/health":
            return self._send(200, {"status": "ok", "engine": "ortools-cp-sat"})
        self._send(404, {"error": "not found"})

    def do_POST(self):
        if self.path != "/solve":
            return self._send(404, {"error": "not found"})
        if self.token and self.headers.get("Authorization", "") != f"Bearer {self.token}":
            return self._send(401, {"error": "unauthorized"})
        length = int(self.headers.get("Content-Length", 0))
        if length > 5_000_000:
            return self._send(413, {"error": "payload too large"})
        try:
            data = json.loads(self.rfile.read(length))
            result = solve(data["problem"], int(data.get("time_limit", 20)))
            self._send(200, result)
        except Exception as exc:  # never leak stack traces to clients
            sys.stderr.write(f"solver error: {exc}\n")
            self._send(400, {"error": "invalid problem"})

    def log_message(self, fmt, *args):
        sys.stderr.write("[solver] " + fmt % args + "\n")


if __name__ == "__main__":
    ap = argparse.ArgumentParser()
    ap.add_argument("--port", type=int, default=8765)
    ap.add_argument("--host", default="127.0.0.1")
    ap.add_argument("--file", help="solve a problem JSON file and print the result")
    ap.add_argument("--time-limit", type=int, default=20)
    a = ap.parse_args()
    if a.file:
        with open(a.file) as fh:
            data = json.load(fh)
        res = solve(data.get("problem", data), a.time_limit)
        print(json.dumps({k: v for k, v in res.items() if k != "entries"} | {"entries": len(res["entries"])}, indent=2))
        sys.exit(0)
    Handler.token = os.environ.get("EDV_SOLVER_TOKEN", "")
    print(f"CREDORA OR-Tools solver listening on http://{a.host}:{a.port}")
    ThreadingHTTPServer((a.host, a.port), Handler).serve_forever()

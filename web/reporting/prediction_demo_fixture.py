from datetime import date, timedelta

from prediction import VERSION


def fixture():
    datasets = {name: [] for name in ("yield", "delay", "revenue", "issues")}
    for index in range(20):
        origin = date(2024, 1, 1) + timedelta(days=30 * index)
        observed = origin + timedelta(days=20)
        cycle = {
            "commodity": "milkfish", "production_system": "cage",
            "stocked_count": 1000 + index * 20, "expected_kg": 200 + index * 4, "culture_days": 20,
        }
        for name, value, features in (
            ("yield", 210 + index * 4, cycle),
            ("delay", index % 2, cycle),
            ("issues", index % 2, {"category": "unknown"}),
        ):
            datasets[name].append({"id": str(index), "origin": origin.isoformat(),
                                   "observed": observed.isoformat(), "target": value,
                                   "features": features.copy()})
        month = date(2024 + index // 12, 1 + index % 12, 1)
        next_month = (month.replace(day=28) + timedelta(days=4)).replace(day=1)
        datasets["revenue"].append({
            "id": str(index), "origin": month.isoformat(), "observed": next_month.isoformat(),
            "target": 2000 + index * 100, "features": {"previous_gross": 1900 + index * 100},
        })
    return {"version": VERSION, "source": "synthetic", "rows": datasets}



"""Portfolio packaging: regression tests for the original pure-Python logic."""
import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "source" / "recommend"))
from algorithm import group_stations, recommend_stations
from distance import calculate_distance


def station(id, name, line, longitude):
    return dict(id=id, name=name, line=line, latitude=0, longitude=longitude)


def participant(id, longitude):
    return dict(id=id, name=f"participant-{id}", latitude=0, longitude=longitude)


class RecommendationTests(unittest.TestCase):
    def test_haversine(self):
        self.assertEqual(calculate_distance(37, 127, 37, 127), 0)
        self.assertAlmostEqual(calculate_distance(0, 0, 0, 1), 111.195, places=2)

    def test_merge_nearby_same_name_only(self):
        records = [
            station(1, "A", "1", 0),
            station(2, "A", "2", 0.003),
            station(3, "A", "3", 0.02),
            station(4, "B", "1", 0),
        ]
        groups = group_stations(records)
        self.assertEqual(len(groups), 3)
        self.assertIn([1, 2], [g["station_ids"] for g in groups])
        self.assertEqual(len(records), 4)

    def test_efficiency_and_fairness_diverge(self):
        participants = [participant(1, 0), participant(2, 0), participant(3, 2)]
        stations = [station(1, "A", "1", 0), station(2, "B", "1", 1),
                    station(3, "C", "1", 2)]
        ranks = recommend_stations(participants, stations)
        self.assertEqual(ranks["efficiency"][0]["station_name"], "A")
        self.assertEqual(ranks["fairness"][0]["station_name"], "B")
        self.assertEqual(len(ranks["efficiency"]), 3)
        self.assertEqual(ranks["fairness"][0]["rank"], 1)

    def test_empty_participant_input(self):
        with self.assertRaises(ValueError):
            recommend_stations([], [station(1, "A", "1", 0)])


if __name__ == "__main__":
    unittest.main()

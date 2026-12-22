"""Offline regression tests for exact-commit CI result reuse."""
import pathlib
import sys
import unittest

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parents[1] / "bin"))
from ci_reuse import SUITES, all_jobs_passed, canonical_run, proven_run

REPO = "example/studio"
SHA = "a" * 40
WORKFLOW = "creative-stability.yml"


def run(**overrides):
    data = {
        "id": 123, "run_number": 5, "run_attempt": 1,
        "head_sha": SHA, "head_branch": "develop", "event": "push",
        "head_repository": {"full_name": REPO},
        "status": "completed", "conclusion": "success",
    }
    data.update(overrides)
    return data


def jobs():
    return [{"name": name, "status": "completed", "conclusion": "success"}
            for name in SUITES[WORKFLOW]]


class ReuseTests(unittest.TestCase):
    def proof(self, runs, result_jobs=None):
        def get(path):
            if "/workflows/" in path:
                return {"total_count": len(runs), "workflow_runs": runs}
            self.assertIn("/runs/123/attempts/1/jobs", path)
            results = jobs() if result_jobs is None else result_jobs
            return {"total_count": len(results), "jobs": results}
        return proven_run(get, REPO, SHA, WORKFLOW, 0)

    def test_complete_exact_result(self):
        self.assertEqual(self.proof([run()]), 123)

    def test_only_trusted_develop_push_same_sha(self):
        for overrides in (
            {"head_sha": "b" * 40}, {"head_branch": "main"},
            {"event": "pull_request"}, {"event": "workflow_dispatch"},
            {"head_repository": {"full_name": "someone/fork"}}, {"head_repository": None},
        ):
            with self.subTest(overrides=overrides):
                self.assertIsNone(self.proof([run(**overrides)]))

    def test_no_result(self):
        self.assertIsNone(self.proof([]))

    def test_failed_cancelled_and_pending(self):
        for status, conclusion in (("completed", "failure"), ("completed", "cancelled"),
                                   ("in_progress", None), ("queued", None)):
            self.assertIsNone(self.proof([run(status=status, conclusion=conclusion)]))

    def test_newest_attempt_must_pass(self):
        self.assertIsNone(self.proof([run(), run(run_attempt=2, conclusion="failure")]))

    def test_missing_skipped_failed_or_duplicate_jobs(self):
        result = jobs()
        self.assertIsNone(self.proof([run()], result[:-1]))
        for conclusion in ("skipped", "failure", "cancelled", "neutral"):
            mutated = [dict(job) for job in result]
            mutated[0]["conclusion"] = conclusion
            self.assertIsNone(self.proof([run()], mutated))
        self.assertIsNone(self.proof([run()], result + [result[0]]))

    def test_bounded_wait_for_canonical_run(self):
        clock = [0]
        def now():
            return clock[0]
        def sleep(seconds):
            clock[0] += seconds
        def get(path):
            if "/workflows/" in path:
                result = run(status="queued", conclusion=None) if now() < 15 else run()
                return {"total_count": 1, "workflow_runs": [result]}
            return {"total_count": len(jobs()), "jobs": jobs()}
        self.assertEqual(proven_run(get, REPO, SHA, WORKFLOW, 20, now, sleep), 123)
        self.assertEqual(clock[0], 15)
        clock[0] = 0
        self.assertIsNone(proven_run(get, REPO, SHA, WORKFLOW, 5, now, sleep))
        self.assertEqual(clock[0], 5)

    def test_incomplete_response(self):
        self.assertIsNone(proven_run(lambda _: {"total_count": 101, "workflow_runs": [run()]},
                                     REPO, SHA, WORKFLOW, 0))


if __name__ == "__main__":
    unittest.main()

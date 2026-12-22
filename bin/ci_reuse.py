#!/usr/bin/env python3
"""Reuse a completed, full develop push validation for an identical Git commit.

Unproven, failed, stale, partial, missing or API-unavailable results never suppress tests.
This helper only makes read requests to the repository's Actions API.
"""
import argparse
import http.client
import json
import os
import re
import time
from urllib.parse import urlencode

SUITES = {
    "creative-stability.yml": {"browser-social", "browser-catalogue", "offline", "agent-integration"},
    "security-audit.yml": {"security", "behavioral-security", "secret-history"},
    "neural-acceptance.yml": {"voice", "zipvoice-finetune-image"},
}


def canonical_run(runs, repo, sha):
    matched = [
        run for run in runs
        if run.get("head_sha") == sha
        and run.get("head_branch") == "develop"
        and run.get("event") == "push"
        and (run.get("head_repository") or {}).get("full_name", "").lower() == repo.lower()
    ]
    if not matched:
        return None
    return max(matched, key=lambda run: (run["run_number"], run["run_attempt"]))


def all_jobs_passed(jobs, required):
    # A successful workflow can contain skipped jobs; those are not test evidence.
    by_name = {}
    for job in jobs:
        name = job.get("name")
        if name in required:
            if name in by_name:
                return False
            by_name[name] = job
    return all(
        name in by_name
        and by_name[name].get("status") == "completed"
        and by_name[name].get("conclusion") == "success"
        for name in required
    )


def proven_run(get, repo, sha, workflow, wait_seconds,
               now=time.monotonic, sleep=time.sleep):
    prefix = f"/repos/{repo}/actions"
    query = urlencode({
        "branch": "develop", "event": "push", "head_sha": sha, "per_page": 100
    })
    endpoint = f"{prefix}/workflows/{workflow}/runs?{query}"
    deadline = now() + wait_seconds
    while True:
        response = get(endpoint)
        if response["total_count"] > 100:
            return None  # Do not infer the latest result from an incomplete list.
        run = canonical_run(response["workflow_runs"], repo, sha)
        if run is None:
            return None
        if run["status"] == "completed":
            if run["conclusion"] != "success":
                return None
            result = get(f"{prefix}/runs/{run['id']}/attempts/{run['run_attempt']}/jobs?per_page=100")
            if result["total_count"] > 100 or not all_jobs_passed(result["jobs"], SUITES[workflow]):
                return None
            return run["id"]
        remaining = deadline - now()
        if remaining <= 0:
            return None
        sleep(min(15, remaining))


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("workflow", choices=SUITES)
    parser.add_argument("--wait", type=int, default=0, choices=range(601), metavar="SECONDS")
    args = parser.parse_args()
    run_id = None
    try:
        # Exact Git SHA, trusted repository and only pushes to promotion branches.
        repo, sha = os.environ["GITHUB_REPOSITORY"], os.environ["GITHUB_SHA"]
        if (os.environ["GITHUB_EVENT_NAME"] == "push"
                and os.environ["GITHUB_REF"] in ("refs/heads/main", "refs/heads/production")
                and re.fullmatch(r"[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+", repo)
                and re.fullmatch(r"[a-f0-9]{40}", sha)):
            token = os.environ["GH_TOKEN"]
            def get(path):
                # The destination is fixed to GitHub.com and redirects are never followed.
                # This keeps the short-lived read-only token on the intended TLS origin.
                connection = http.client.HTTPSConnection("api.github.com", timeout=15)
                try:
                    connection.request("GET", path, headers={
                        "Authorization": f"Bearer {token}",
                        "Accept": "application/vnd.github+json",
                        "X-GitHub-Api-Version": "2022-11-28",
                    })
                    response = connection.getresponse()
                    if response.status != 200:
                        raise RuntimeError(f"GitHub API status {response.status}")
                    return json.load(response)
                finally:
                    connection.close()

            run_id = proven_run(get, repo, sha, args.workflow, args.wait)
    except Exception as exc:
        # A temporary API error is not proof; do not print response bodies, headers or tokens.
        print(f"Validation reuse unavailable ({type(exc).__name__}); running full checks.")
    with open(os.environ["GITHUB_OUTPUT"], "a", encoding="utf-8") as output:
        output.write(f"reuse={'true' if run_id is not None else 'false'}\n")
    message = (
        f"Reusing full develop validation for this exact commit: run {run_id}."
        if run_id is not None else
        "No verified complete develop validation found. Running all checks."
    )
    print(message)
    summary = os.environ.get("GITHUB_STEP_SUMMARY")
    if summary:
        with open(summary, "a", encoding="utf-8") as output:
            output.write(message + "\n")


if __name__ == "__main__":
    main()

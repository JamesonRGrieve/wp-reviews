#!/usr/bin/env bash
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# The gate. It never runs on the desktop. It runs in one of two places:
#
#   GitHub Actions (.github/workflows/ci.yml), with the tools the workflow installed on PATH. CI_RUNTIME=local.
#
#   A build runner lane, in the repo or a gate worktree of it at the commit being gated (Git and Commits: no exports):
#     git -C <repo> -c core.hooksPath=/dev/null worktree add <repo>-wt/<agent>-<job> <sha>
#     systemd-run --user --scope -p MemoryMax=<cap> -p MemorySwapMax=0 \
#       setsid -w env MEMORY_CAP=<cap> taskset -c <cores> bash <worktree>/tools/ci.sh <result dir> [fast|all|compat|bootstrap]
#   Tools then run in throwaway podman containers built from tools/ci/*.Containerfile. CI_RUNTIME=podman (default).
#
# Fast tier: ratchet self-test → install (composer, uv; frozen) → hard gates (php -l, PHP-CS-Fixer zero diff, ruff
# format zero diff, composer validate + audit) → each measuring tool into <result dir>/measure/<tool>.{out,rc} →
# `ratchet.py check fast`. Slow tier, only once fast is green: PHPUnit (JUnit + Clover) and pytest (JUnit + coverage)
# → `ratchet.py check slow` → `ratchet.py final`. Exit 0 only when every gate passed and the baseline is current.
# Compat (a second PHP version, CI_RUNTIME=local only): php -l and PHPUnit on the PHP on PATH, with the locked
# dependencies. It judges no ratchet: the metrics are measured once, on the version in php.Containerfile.
# Bootstrap (a new repo's first run, and any dependency bump; runner lane only): resolve the lockfiles and apply both
# formatters, as one patch to commit; run it in a gate worktree, which it leaves dirty.
set -uo pipefail

job="wp-ci-$$"
# podman's images and containers, in RAM: on the runner's disk, apt and dpkg wait for a sync on nearly every file.
store="/dev/shm/$job"
# Rootless podman takes another store only from its own flags: CONTAINERS_STORAGE_CONF doesn't move it.
podman() { command podman --root "$store/root" --runroot "$store/run" "$@"; }

main() {
	local result="${1:?usage: tools/ci.sh <result dir> [fast|all|compat|bootstrap]}" tiers="${2:-all}"
	local repo measure verdicts runtime="${CI_RUNTIME:-podman}"
	repo="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
	mkdir -p "$result" || return 1
	result="$(cd "$result" && pwd)"
	measure="$result/measure"
	verdicts="$result/verdicts.jsonl"
	mkdir -p "$measure" "$repo/.ci" && : >"$verdicts"

	if [ -n "$(git -c safe.directory='*' -C "$repo" --no-optional-locks status --porcelain --untracked-files=normal)" ]; then
		echo "ci: FAIL, $repo has uncommitted changes; the gate runs one commit" >&2
		return 1
	fi
	echo "ci: commit $(git -c safe.directory='*' -C "$repo" rev-parse HEAD) in $repo (runtime $runtime)"

	step "ratchet self-test" python3 -I "$repo/tools/test_ratchet.py" || return 1

	local -a php py
	case "$runtime" in
	podman)
		# Rootless podman gives each container a cgroup outside the job's scope, where the lane's memory cap does not
		# reach. Without one of its own a container stays in the scope; a build step always has one, so it is capped.
		local cap="${MEMORY_CAP:-8g}"
		export CONTAINERS_CONF_OVERRIDE="$repo/tools/ci/containers.conf"
		trap cleanup EXIT
		mkdir -m 700 "$store" || return 1
		step "php image" podman build -q --network host --memory "$cap" --memory-swap "$cap" -t "localhost/$job-php" -f "$repo/tools/ci/php.Containerfile" "$repo/tools/ci" || return 1
		step "python image" podman build -q --network host --memory "$cap" --memory-swap "$cap" -t "localhost/$job-python" -f "$repo/tools/ci/python.Containerfile" "$repo/tools/ci" || return 1
		php=(podman run --rm --cgroups=disabled --network host -v "$repo:/app:Z" -w /app -e COMPOSER_IPRESOLVE=4 "localhost/$job-php")
		py=(podman run --rm --cgroups=disabled --network host -v "$repo:/app:Z" -w /app -e UV_PROJECT_ENVIRONMENT=/app/.venv
			-e UV_LINK_MODE=copy -e UV_PYTHON_DOWNLOADS=never "localhost/$job-python")
		;;
	local)
		cd "$repo" || return 1
		export COMPOSER_IPRESOLVE=4 UV_PROJECT_ENVIRONMENT="$repo/.venv" UV_LINK_MODE=copy UV_PYTHON_DOWNLOADS=never
		php=(env)
		py=(env)
		;;
	*)
		echo "ci: FAIL, CI_RUNTIME must be podman or local, not '$runtime'" >&2
		return 1
		;;
	esac

	if [ "$tiers" = bootstrap ]; then
		[ "$runtime" = podman ] || { echo "ci: FAIL, bootstrap runs on a runner lane only" >&2; return 1; }
		step "composer update" "${php[@]}" composer update --no-interaction --no-progress --no-scripts || return 1
		step "uv lock" "${py[@]}" uv lock || return 1
		step "uv sync" "${py[@]}" uv sync --frozen || return 1
		step "php-cs-fixer fix" "${php[@]}" vendor/bin/php-cs-fixer fix || return 1
		step "ruff format" "${py[@]}" uv run --frozen ruff format . || return 1
		git -c safe.directory='*' -C "$repo" add --intent-to-add -- composer.lock uv.lock || return 1
		git -c safe.directory='*' -C "$repo" diff --binary >"$result/bootstrap.patch" || return 1
		echo "ci: $result/bootstrap.patch holds the lockfiles and formatting; apply and commit it, then run the gate"
		return 0
	fi

	if [ "$tiers" = compat ]; then
		[ "$runtime" = local ] || { echo "ci: FAIL, compat runs with CI_RUNTIME=local only" >&2; return 1; }
		compat
		return $?
	fi

	# ---- install and hard gates --------------------------------------------------------------------------------
	local -a php_files=()
	mapfile -d '' php_files < <(git -c safe.directory='*' -C "$repo" ls-files -z -- '*.php')
	step "composer validate" "${php[@]}" composer validate --strict || return 1
	step "composer install" "${php[@]}" composer install --no-interaction --no-progress --no-scripts || return 1
	step "composer audit" "${php[@]}" composer audit --no-interaction || return 1
	step "uv sync" "${py[@]}" uv sync --frozen || return 1
	if [ "${#php_files[@]}" -gt 0 ]; then
		step "php -l" "${php[@]}" php -l "${php_files[@]}" || return 1
	fi
	step "php-cs-fixer (zero diff)" "${php[@]}" vendor/bin/php-cs-fixer fix --dry-run --diff || return 1
	step "ruff format (zero diff)" "${py[@]}" uv run --frozen ruff format --diff . || return 1

	# ---- fast tier: measure, then judge ------------------------------------------------------------------------
	record "$measure" phpstan "${php[@]}" vendor/bin/phpstan analyse --error-format=json --no-progress --memory-limit=2G
	record "$measure" psalm "${php[@]}" vendor/bin/psalm --no-progress --no-cache --stats
	record "$measure" basedpyright "${py[@]}" uv run --frozen basedpyright --outputjson
	record "$measure" ruff "${py[@]}" uv run --frozen ruff check --output-format json .
	record "$measure" vulture "${py[@]}" uv run --frozen vulture tools --min-confidence 80
	local -a scripts=()
	mapfile -d '' scripts < <(git -c safe.directory='*' -C "$repo" ls-files -z -- '*.sh')
	if [ "${#scripts[@]}" -eq 0 ]; then
		: >"$measure/shellcheck.out" && echo 0 >"$measure/shellcheck.rc"
	else
		record "$measure" shellcheck "${py[@]}" uv run --frozen shellcheck -f json1 "${scripts[@]}"
	fi
	record "$measure" scan python3 -I "$repo/tools/ratchet.py" scan "$repo" /dev/stdout
	show_findings "$measure" phpstan psalm basedpyright ruff vulture shellcheck
	step "ratchet check fast" python3 -I "$repo/tools/ratchet.py" check fast "$measure" "$repo/.ratchet-baseline.json" "$verdicts" || return 1
	[ "$tiers" = fast ] && { python3 -I "$repo/tools/ratchet.py" final "$verdicts" "$repo/.ratchet-baseline.json"; return $?; }

	# ---- slow tier ---------------------------------------------------------------------------------------------
	# PHPUnit runs once the plugin has PHP source: with none, its coverage report is empty and its metrics are not
	# measured (ratchet.py seeds them on the first run that has them, and from then on they must be measured).
	if [ -n "$(git -c safe.directory='*' -C "$repo" ls-files -- 'src/*.php')" ]; then
		"${php[@]}" php -d pcov.enabled=1 vendor/bin/phpunit --log-junit .ci/junit-php.xml --coverage-clover .ci/clover.xml
		save_report "$measure" phpunit-junit "$repo/.ci/junit-php.xml"
		save_report "$measure" phpunit-clover "$repo/.ci/clover.xml"
	else
		echo "ci: phpunit not run (no PHP source yet)"
	fi
	"${py[@]}" uv run --frozen pytest --junitxml=.ci/junit-py.xml --cov=tools --cov-branch \
		--cov-report=json:.ci/coverage-py.json
	save_report "$measure" pytest-junit "$repo/.ci/junit-py.xml"
	save_report "$measure" pytest-coverage "$repo/.ci/coverage-py.json"
	show_untested "$repo"
	step "ratchet check slow" python3 -I "$repo/tools/ratchet.py" check slow "$measure" "$repo/.ratchet-baseline.json" "$verdicts" || return 1
	python3 -I "$repo/tools/ratchet.py" final "$verdicts" "$repo/.ratchet-baseline.json"
}

step() {
	local name="$1"
	shift
	echo "ci: $name"
	if ! "$@"; then
		echo "ci: FAIL $name" >&2
		return 1
	fi
}

# The plugin on the PHP version on PATH. A skeleton with no PHP source has nothing to check.
compat() {
	local -a files=()
	mapfile -d '' files < <(git -c safe.directory='*' ls-files -z -- '*.php')
	step "php -l" php -l "${files[@]}" || return 1
	if [ -z "$(git -c safe.directory='*' ls-files -- 'src/*.php')" ]; then
		echo "ci: phpunit not run (no PHP source yet)"
		return 0
	fi
	step "composer install" composer install --no-interaction --no-progress --no-scripts || return 1
	step "phpunit" vendor/bin/phpunit
}

# Save a tool's output and exit status for ratchet.py to parse; the tool's own exit status is judged there.
record() {
	local dir="$1" name="$2"
	shift 2
	echo "ci: measure $name"
	"$@" >"$dir/$name.out" 2>"$dir/$name.err"
	echo $? >"$dir/$name.rc"
}

# Print what each tool reported, so the log names every finding behind a count.
show_findings() {
	local dir="$1" name
	shift
	for name in "$@"; do
		[ "$(cat "$dir/$name.rc")" = 0 ] && continue
		echo "ci: $name reported:"
		head -c 60000 "$dir/$name.out"
		head -c 4000 "$dir/$name.err"
		echo
	done
}

# Print the lines and branches no test reaches, so the log names what a coverage below 100% is missing.
show_untested() {
	python3 -I - "$1/.ci" <<-'PYTHON'
		import json, sys, xml.etree.ElementTree as ElementTree
		from pathlib import Path

		reports = Path(sys.argv[1])
		if (reports / "coverage-py.json").exists():
		    for name, found in json.loads((reports / "coverage-py.json").read_text())["files"].items():
		        for line in found["missing_lines"]:
		            print(f"ci: untested {name}:{line}")
		        for start, end in found.get("missing_branches", []):
		            print(f"ci: untested {name}:{start} (branch to {end})")
		if (reports / "clover.xml").exists():
		    for source in ElementTree.parse(reports / "clover.xml").iter("file"):
		        for line in source.iter("line"):
		            if line.get("type") == "stmt" and line.get("count") == "0":
		                print(f"ci: untested {source.get('name')}:{line.get('num')}")
	PYTHON
}

# A test runner writes its report to a file; a missing report is saved as an empty output with status 1.
save_report() {
	local dir="$1" name="$2" file="$3"
	if [ -f "$file" ]; then
		cp "$file" "$dir/$name.out" && echo 0 >"$dir/$name.rc"
	else
		: >"$dir/$name.out" && echo 1 >"$dir/$name.rc"
	fi
}

cleanup() {
	# The files belong to other users of podman's namespace. The plain call has not mounted this store.
	command podman unshare rm -rf "$store"
}

main "$@"

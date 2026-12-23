#!/usr/bin/env bash
# Runs release.yml's shell steps, read out of the workflow itself, against
# fixture changelogs, tags and repositories. `gh` is a stub that records its
# arguments, so nothing reaches GitHub.
set -euo pipefail

WORKFLOW=$(realpath "${1:-.github/workflows/release.yml}")
WORK=$(mktemp -d)
trap 'rm -rf "$WORK"' EXIT

failures=0

fail() {
    echo "::error::$1"
    failures=$((failures + 1))
}

step_field() {
    local name=$1 field=$2 count
    count=$(yq "[.jobs.release.steps[] | select(.name == \"$name\")] | length" < "$WORKFLOW")
    if [ "$count" != 1 ]; then
        echo "::error::release.yml has $count steps named \"$name\", not one." >&2
        exit 1
    fi
    yq ".jobs.release.steps[] | select(.name == \"$name\") | $field" < "$WORKFLOW"
}

# GitHub writes an expression's value into the step's text before the shell
# reads it, so a tag that reaches the script that way is code, not data.
expand() {
    local text=$1 tag=$2
    text=${text//'${{ github.ref }}'/"refs/tags/$tag"}
    text=${text//'${{ github.ref_name }}'/"$tag"}
    text=${text//'${{ steps.changelog.outputs.tag }}'/"$tag"}
    text=${text//'${{ secrets.GITHUB_TOKEN }}'/stub-token}
    if [[ $text == *'${{'* ]]; then
        echo "::error::A release step uses an expression this check does not model: ${text#*'${{'}" >&2
        exit 1
    fi
    printf '%s' "$text"
}

# run_step <step name> <tag> <directory>: runs the step as the runner would,
# with the tag in GITHUB_REF and the step's own env; leaves its exit code in
# $status, its outputs in <directory>/.output and gh's arguments in
# <directory>/.gh-args.
run_step() {
    local name=$1 tag=$2 dir=$3 raw script line
    local -a env_vars=()
    raw=$(step_field "$name" .run)
    script=$(expand "$raw" "$tag")
    while IFS= read -r line; do
        [ -n "$line" ] && env_vars+=("$(expand "$line" "$tag")")
    done < <(step_field "$name" '.env // {} | to_entries | .[] | .key + "=" + .value')
    : > "$dir/.output"
    printf '%s\n' "$script" > "$WORK/step.sh"
    status=0
    (cd "$dir" && env -i PATH="$WORK/stub:$PATH" HOME="$WORK" GITHUB_REF="refs/tags/$tag" GITHUB_OUTPUT="$dir/.output" \
        GH_ARGS="$dir/.gh-args" "${env_vars[@]}" bash -e "$WORK/step.sh") > "$dir/.log" 2>&1 || status=$?
}

mkdir -p "$WORK/stub"
cat > "$WORK/stub/gh" <<'STUB'
#!/usr/bin/env bash
printf '%s\n' "$@" > "$GH_ARGS"
STUB
chmod +x "$WORK/stub/gh"

INJECTIONS=('v1.0.0`touch pwned`' 'v1.0.0$(touch pwned)')

# Extract changelog for tag
notes_dir() {
    local dir
    dir=$(mktemp -d -p "$WORK")
    printf '%s' "$1" > "$dir/CHANGELOG.md"
    echo "$dir"
}

CHANGELOG=$'# Changelog\n\n## [Unreleased]\n\n## [0x14x0]\n\n- look-alike notes\n\n## [0.14.0]\n\n- release notes\n\n## [0.13.0]\n\n- older notes\n'

dir=$(notes_dir "$CHANGELOG")
run_step "Extract changelog for tag" v0.14.0 "$dir"
if [ "$status" != 0 ] || [ "$(cat "$dir/release-notes.md")" != $'\n- release notes' ] || [ "$(cat "$dir/.output")" != "tag=v0.14.0" ]; then
    fail "Extract changelog for tag did not pick [0.14.0] alone past a [0x14x0] look-alike: exit $status, output $(cat "$dir/.output"), notes $(cat "$dir/release-notes.md" 2> /dev/null)"
fi

for case in "v0.15.0|$CHANGELOG" "v0.12.0|"$'## [Unreleased]\n\n## [0.12.0]\n  \n\n## [0.11.0]\n\n- older notes\n'; do
    dir=$(notes_dir "${case#*|}")
    run_step "Extract changelog for tag" "${case%%|*}" "$dir"
    if [ "$status" = 0 ] || [ -s "$dir/.output" ]; then
        fail "Extract changelog for tag passed ${case%%|*} with empty notes: exit $status, output $(cat "$dir/.output")"
    fi
done

# Create GitHub release
for tag in v0.14.0 "${INJECTIONS[@]}"; do
    dir=$(mktemp -d -p "$WORK")
    run_step "Create GitHub release" "$tag" "$dir"
    if [ "$status" != 0 ] || [ "$(cat "$dir/.gh-args" 2> /dev/null)" != "$(printf '%s\n' release create "$tag" --title "$tag" --notes-file release-notes.md)" ]; then
        fail "Create GitHub release did not pass $tag to gh as one argument: exit $status, gh got $(cat "$dir/.gh-args" 2> /dev/null)"
    fi
done

# Check the tag is the release commit
repo() {
    local dir
    dir=$(mktemp -d -p "$WORK")
    git -C "$dir" init -q -b main
    echo "$dir"
}

commit() {
    local dir=$1 changelog=$2
    printf '%s' "$changelog" > "$dir/CHANGELOG.md"
    git -C "$dir" add CHANGELOG.md
    git -C "$dir" -c user.useConfigOnly=false -c commit.gpgSign=false commit -q -m "${3:-change}"
}

export GIT_AUTHOR_NAME=fixture GIT_AUTHOR_EMAIL='' GIT_COMMITTER_NAME=fixture GIT_COMMITTER_EMAIL=''

RELEASED=$'## [Unreleased]\n\n## [0.14.0]\n\n- release notes\n\n## [0.13.0]\n\n- older notes\n'

# release_repo <directory> <released changelog>: main holds 0.13.0, a release
# branch moves the notes under [0.14.0], and main merges it with a merge commit.
release_repo() {
    local dir=$1
    commit "$dir" $'## [Unreleased]\n\n- release notes\n\n## [0.13.0]\n\n- older notes\n'
    git -C "$dir" checkout -q -b release
    commit "$dir" "$2"
    git -C "$dir" checkout -q main
    git -C "$dir" -c user.useConfigOnly=false -c commit.gpgSign=false merge -q --no-ff -m merge release
}

check_tag() {
    local dir=$1 tag=$2 at=$3
    git -C "$dir" update-ref refs/remotes/origin/main main
    git -C "$dir" checkout -q --detach "$at"
    run_step "Check the tag is the release commit" "$tag" "$dir"
}

dir=$(repo)
release_repo "$dir" "$RELEASED"
check_tag "$dir" v0.14.0 main
if [ "$status" != 0 ]; then
    fail "Check the tag is the release commit refused a tag on the release merge: $(cat "$dir/.log")"
fi

dir=$(repo)
release_repo "$dir" $'## [Unreleased]\n\n- left behind\n\n## [0.14.0]\n\n- release notes\n'
check_tag "$dir" v0.14.0 main
[ "$status" != 0 ] || fail "Check the tag is the release commit passed a tag with content under [Unreleased]."

dir=$(repo)
release_repo "$dir" "$RELEASED"
commit "$dir" "$RELEASED"$'\n' later
check_tag "$dir" v0.14.0 main
[ "$status" != 0 ] || fail "Check the tag is the release commit passed a tag on a later commit than the release merge."

dir=$(repo)
release_repo "$dir" "$RELEASED"
check_tag "$dir" v0.14.0 release
[ "$status" != 0 ] || fail "Check the tag is the release commit passed a tag off main's first-parent line."

# A tag that is shell code runs nothing in any step.
for tag in "${INJECTIONS[@]}"; do
    dir=$(notes_dir "$CHANGELOG")
    run_step "Extract changelog for tag" "$tag" "$dir"
    [ ! -e "$dir/pwned" ] || fail "Extract changelog for tag ran a command from the tag $tag."

    dir=$(mktemp -d -p "$WORK")
    run_step "Create GitHub release" "$tag" "$dir"
    [ ! -e "$dir/pwned" ] || fail "Create GitHub release ran a command from the tag $tag."

    dir=$(repo)
    release_repo "$dir" "$RELEASED"
    check_tag "$dir" "$tag" main
    [ ! -e "$dir/pwned" ] || fail "Check the tag is the release commit ran a command from the tag $tag."
done

if [ "$failures" != 0 ]; then
    exit 1
fi

echo "release.yml's shell steps passed every case."

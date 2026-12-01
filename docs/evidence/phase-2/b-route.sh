#!/usr/bin/env bash
# Route B of the study: an isolated tool root with the kit's exact policy. Sourced by real-install-inner.sh, which
# provides run and gate (study-lib.sh), kit_setup, graph_sha, tool_rules, tool_ownconfig, $w, $policy, $PHP_VERSION and the
# study's composer flags. The two mandatory gates are fail-closed: a failed pre-resolution policy gate stops the case
# before resolution, and a failed post-installation gate or platform check stops it before any tool run is recorded as
# a positive result. Baseline and route A cases stay diagnostic and report their failures.
b_route() { # b_route <highest|lowest>
  local lane="$1" platform extra=() d
  d="$w/B-$lane"
  mkdir -p "$d" && cd "$d" || return 1
  if [[ "$lane" == lowest ]]; then platform='{"php":"8.4.0"}'; extra=(--prefer-lowest); else platform='{}'; fi
  jq -n --argjson policy "$policy" --argjson platform "$platform" \
    '{name:"study/per-cs-kit-tool-root",description:"Isolated tool root used by the Phase 2 study",license:"proprietary",type:"project",require:{},config:{policy:$policy,platform:$platform}}' > composer.json
  kit_setup "$d"
  if ! (cd "$d" && run "B-$lane-policy-before-resolution" "B-$lane.pre" bash -c 'mkdir -p scripts && cp "$KIT_SCRIPTS/verify-dependency-policy.sh" scripts/ && bash scripts/verify-dependency-policy.sh policy'); then
    rec "B-$lane-stopped" "not resolved" "the mandatory pre-resolution policy gate failed"
    return 1
  fi
  if ! run "B-$lane-require" "B-$lane" composer require maatify/php-per-cs-kit:^1.0 ${extra[@]+"${extra[@]}"} ${cflags[@]+"${cflags[@]}"}; then
    rec "B-$lane-stopped" "not installed" "resolution or installation failed"
    return 1
  fi
  rec "B-$lane-graph-sha256" "$(graph_sha composer.lock)" "$(jq '(.packages + .["packages-dev"]) | length' composer.lock) packages; fixer $(jq -r '[(.packages + .["packages-dev"])[] | select(.name=="friendsofphp/php-cs-fixer") | .version][0]' composer.lock); platform $(composer config platform --json | jq -c .)"
  if ! gate "B-$lane" "$d"; then
    rec "B-$lane-tool-not-run" "not a positive result" "a mandatory post-installation gate or the actual-platform check failed"
    return 1
  fi
  tool_rules "B-$lane" "$d/vendor/bin/php-cs-fixer"
  [[ "$lane" == highest ]] && tool_ownconfig "B-$lane" "$d/vendor/bin/php-cs-fixer"
  return 0
}

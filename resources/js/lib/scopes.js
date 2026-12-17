// The scopes as the pages show them: the top ones, and the sub-scopes of the family being looked at.
// navScopes comes in tree order, each sub-scope with the key of its parent.

export const topScopes = (scopes) => scopes.filter((s) => !s.parent);

export const childrenOf = (scopes, key) => (key ? scopes.filter((s) => s.parent === key) : []);

/** The top scope of the family a scope belongs to: itself, or its parent. */
export function familyOf(scopes, key) {
    const scope = scopes.find((s) => s.key === key);
    return scope ? (scope.parent ?? scope.key) : null;
}

// jsdom has no SVG layout. Charts (Unovis) measure text and boxes after rendering, on animation frames that can land
// after a test ends; report empty measurements instead of throwing.
if (typeof SVGElement !== 'undefined') {
  const proto = SVGElement.prototype as unknown as Record<string, unknown>
  if (!('getComputedTextLength' in proto)) Object.defineProperty(proto, 'getComputedTextLength', { value: () => 0 })
  if (!('getBBox' in proto)) Object.defineProperty(proto, 'getBBox', { value: () => ({ x: 0, y: 0, width: 0, height: 0 }) })
}

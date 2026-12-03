export function profileChartStyle(canvas) {
  const style = getComputedStyle(canvas)
  const color = name => style.getPropertyValue(name).trim()
  const ink = style.color
  const grid = `rgba(${color('--color-text-rgb')}, .09)`

  return {
    ink,
    grid,
    accent: color('--color-accent'),
    tooltip: {
      backgroundColor: color('--color-surface'),
      titleColor: ink,
      bodyColor: ink,
      borderColor: color('--color-border'),
      borderWidth: 1,
      cornerRadius: 12,
      padding: 12,
      caretSize: 5,
      caretPadding: 8,
      bodySpacing: 6,
      usePointStyle: true,
      titleFont: { family: style.fontFamily, size: 14, weight: 'bold' },
      bodyFont: { family: style.fontFamily, size: 13 },
    },
  }
}

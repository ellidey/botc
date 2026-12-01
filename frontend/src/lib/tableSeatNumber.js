// Use the seat's position for display while actions keep using its stored ID.
export function getTableSeatNumber(seatIds, seatId) {
  const index = seatIds.findIndex(id => Number(id) === Number(seatId))
  return index < 0 ? Number(seatId) : index + 1
}

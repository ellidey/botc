export function isTableVote(nomination) {
  return ['boomdandy', 'fiddler', 'lilmonsta'].includes(nomination?.type)
}


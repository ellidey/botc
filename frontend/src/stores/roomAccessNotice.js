import { ref } from 'vue'

const messages = {
  duplicate: 'Этот стол уже открыт в другой вкладке или на другом устройстве. Закройте его там, чтобы войти здесь.',
  banned: 'Один из рассказчиков добавил вас в банлист.',
  kicked: 'Рассказчик удалил вас из комнаты.',
  removed: 'Вы больше не состоите в этой комнате.',
}

export const roomAccessNotice = ref('')

export function showRoomAccessNotice(reason) {
  roomAccessNotice.value = messages[reason] ?? ''
}

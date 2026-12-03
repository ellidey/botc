export const names = {
  banned_at: 'Дата блокировки', id: 'ID', created_at: 'Создано', updated_at: 'Обновлено', last_seen_at: 'Последний вход',
  table_seat: 'Место', version: 'Версия', name: 'Название', email: 'Email', site_role: 'Права доступа', password: 'Пароль', avatar: 'Аватар',
  identifier: 'Адрес комнаты', type: 'Тип', creator_id: 'Создатель', description: 'Описание',
  image: 'Изображение', cover_image: 'Обложка', color: 'Цвет', json: 'Состав сценария',
  script_id: 'Сценарий', change_note: 'Описание изменений', code: 'Код', team: 'Команда',
  edition: 'Набор', alignment: 'Мировоззрение', image_good: 'Изображение добра', image_evil: 'Изображение зла',
  first_night: 'Порядок первой ночи', other_night: 'Порядок других ночей',
  first_night_reminder: 'Инструкция первой ночи', other_night_reminder: 'Инструкция других ночей',
  reminders: 'Напоминания', reminders_global: 'Общие напоминания', special: 'Особенности', setup: 'Влияет на подготовку',
  user_id: 'Пользователь', body: 'Комментарий', text: 'Текст', room_id: 'Комната', sender_id: 'Отправитель',
  recipient_id: 'Получатель', game_uuid: 'UUID партии', seat_id: 'Номер места', status: 'Статус', messages: 'Сообщения',
}
export const options = {
  admin: 'Администратор', user: 'Пользователь', public: 'Открытая', private: 'Закрытая',
  townsfolk: 'Горожанин', outsider: 'Изгой', minion: 'Приспешник', demon: 'Демон', traveller: 'Путник',
  good: 'Добро', evil: 'Зло', neutral: 'Нейтральное', storyteller: 'Сказочник', chronicler: 'Летописец',
}
export const relations = {
  user_id: 'users', creator_id: 'users', sender_id: 'users', recipient_id: 'users',
  script_id: 'scripts', room_id: 'rooms',
}

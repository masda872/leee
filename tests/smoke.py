"""Integration suite for a disposable MyScent database with the seeded catalogue."""
import concurrent.futures
import http.cookiejar
import json
import os
import pathlib
import re
import secrets
import subprocess
import threading
from urllib.error import HTTPError
from urllib.parse import urlencode
from urllib.request import build_opener, HTTPCookieProcessor, Request

BASE = os.environ.get('MYSCENT_TEST_URL', 'http://127.0.0.1:18409')
DB = os.environ['MYSCENT_TEST_DB']
assert re.fullmatch(r'myscent_qa_[a-z0-9_]+', DB), 'Use a disposable test database'
ADMIN_PASSWORD = pathlib.Path(os.environ['MYSCENT_TEST_ADMIN_PASSWORD_FILE']).read_text().strip()
RUN = secrets.token_hex(4)
CART = '/cart.php'
ACCOUNT = '/account.php'


def sql(statement):
    return subprocess.check_output(['mysql', '-N', DB, '-e', statement], text=True).strip()


class Client:
    def __init__(self):
        self.open = build_opener(HTTPCookieProcessor(http.cookiejar.CookieJar())).open

    def request(self, path, data=None, headers=None):
        request = Request(BASE + path, data, headers or {})
        try:
            with self.open(request, timeout=15) as result:
                return result.status, result.read().decode()
        except HTTPError as error:
            return error.code, error.read().decode()

    def get(self, path):
        code, result = self.request(path)
        assert code == 200 and 'Fatal error' not in result, (path, code)
        return result

    def post(self, path, page, action, summary=False, **fields):
        form = dict(csrf=value(page, 'csrf'), action=action, **fields)
        if summary:
            status, body = self.request(path, urlencode(form).encode(), {'X-Cart-View': 'count'})
            return status, json.loads(body)
        status, body = self.request(path, urlencode(form).encode())
        assert status == 200, (action, status)
        return body


def value(page, name):
    return re.search(r'name="' + name + r'" value="([^"]+)', page)[1]


def add(client, offer, expected=200):
    status, summary = client.post(CART, client.get('/'), 'add', True, offer=offer)
    assert status == expected, summary
    return summary


def user(tag, client=None):
    client = client or Client()
    email = f'{tag}-{RUN}@example.test'
    path = ACCOUNT + '?return=cart'
    checkout = client.post(path, client.get(path), 'register', name=tag, email=email, password='Test password only')
    assert 'Корзина' in checkout
    return client


def confirm(client, page, **changes):
    fields = dict(request_key=value(page, 'request_key'), snapshot=value(page, 'snapshot'),
                  name='Тестовый покупатель', phone='79990001122', address='Проверочный адрес',
                  method='Самовывоз')
    fields.update(changes)
    return client.post(CART, page, 'checkout', **fields)


def stock(offer):
    return tuple(map(int, sql(f'SELECT stock_qty,reserved_qty FROM catalog_offer WHERE id={offer}').split()))


def fault(offer):
    script = (f"DELIMITER $$\nCREATE TRIGGER qa_abort_{RUN} BEFORE UPDATE ON catalog_offer FOR EACH ROW "
              f"BEGIN IF NEW.id={offer} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='qa rollback'; END IF; END$$\n")
    subprocess.run(['mysql', DB], input=script, text=True, check=True)


def last_order():
    return int(sql('SELECT MAX(id) FROM shop_order'))


def passed(case, detail):
    print(f'{case} | PASS | {detail}', flush=True)


def admin_action(admin, tab, action, **fields):
    path = ACCOUNT + '?tab=' + tab
    result = admin.post(path, admin.get(path), action, **fields)
    assert 'role="alert"' not in result, action
    return result


def main():
    admin = Client()
    assert 'Кабинет администратора' in admin.post(ACCOUNT, admin.get(ACCOUNT), 'login',
                                                email='qa-admin@example.test', password=ADMIN_PASSWORD)
    sql('UPDATE catalog_offer SET stock_qty=10,reserved_qty=0 WHERE id IN (1,2,3)')
    unit = int(float(sql('SELECT price FROM catalog_offer WHERE id=1')))
    guest = Client()
    assert 'Ambragio' in guest.get('/?q=AMBRAGIO&category_filter%5B%5D=new&category_filter%5B%5D=unisex&volume_ml%5B%5D=60')
    assert add(guest, 1)['count'] == 1
    buyer = user('customer', guest)
    assert 'data-count="1"' in buyer.get(CART)
    add(buyer, 2)
    result = buyer.post(CART, buyer.get(CART), 'set', True, offer=1, qty=3)[1]
    assert result['lines']['1']['qty'] == 3
    assert result['lines']['1']['sum'] == f'{unit*3:,}'.replace(',', ' ') + ' ₽'
    passed('T01', 'Поиск, фильтрация, гостевая корзина, объединение, две позиции, пересчёт')

    page = buyer.get(CART)
    for qty in [-1, 0, 100000]:
        assert buyer.post(CART, page, 'set', True, offer=1, qty=qty)[0] == 422
    assert 'Введите телефон' in confirm(buyer, page, phone='нет')
    assert 'Укажите адрес' in confirm(buyer, page, address='')
    without_price = int(sql('SELECT MIN(id) FROM catalog_offer WHERE price IS NULL'))
    add(buyer, without_price, 422)
    sql('UPDATE catalog_offer SET price=price+1 WHERE id=1')
    assert 'Корзина или цены изменились' in confirm(buyer, page)
    page = buyer.get(CART)
    sql('UPDATE catalog_offer SET stock_qty=2 WHERE id=1')
    assert 'Изменилось наличие' in confirm(buyer, page)
    sql('UPDATE catalog_offer SET stock_qty=10 WHERE id=1')
    passed('T02', 'Отклонены неверные количества, телефон, пустой адрес, товар без цены, устаревшие цена и остаток')

    before = int(sql('SELECT COUNT(*) FROM shop_order'))
    fault(2)
    try:
        assert 'Не удалось сохранить корзину' in confirm(buyer, page)
        assert int(sql('SELECT COUNT(*) FROM shop_order')) == before
        assert stock(1) == (10, 0) and stock(2) == (10, 0)
        assert 'data-count="4"' in buyer.get(CART)
    finally:
        sql(f'DROP TRIGGER qa_abort_{RUN}')
    passed('T09', 'Сбой второй позиции откатил заказ, строки и резервы, корзина сохранена')
    assert 'Заказ оформлен' in confirm(buyer, page)
    order = last_order()
    assert 'Заказ оформлен' in confirm(buyer, page)
    assert int(sql('SELECT COUNT(*) FROM shop_order')) == before + 1
    assert sql(f'SELECT COUNT(*), SUM(qty) FROM order_line WHERE order_id={order}') == '2\t4'
    assert stock(1) == (10, 3) and stock(2) == (10, 1)
    other = user('other')
    assert other.request(ACCOUNT + '?tab=sales')[0] == 403
    assert f'Заказ №{order}' not in other.get(ACCOUNT + f'?tab=orders&id={order}')
    passed('T03', 'Многопозиционный заказ, резерв, идемпотентность и доступ только владельцу')
    path=ACCOUNT+'?tab=catalog&edit=4'
    refused=admin.post(path, admin.get(path), 'offer', id=1,product=4,label='60 мл',sku='MS-1',
                       volume='60',format='Флакон',concentration='Extrait de Parfum',
                       price=str(unit),stock=2,original_stock=10)
    assert 'Остаток не может быть ниже резерва' in refused and stock(1)==(10,3)
    for status in ['confirmed','paid','shipped','shipped','completed']:
        admin_action(admin, 'sales', 'state', id=order, status=status)
    assert stock(1) == (7, 0) and stock(2) == (9, 0)
    assert 'Завершён' in buyer.get(ACCOUNT + '?tab=orders')
    report=admin.get(ACCOUNT + '?tab=reports')
    expected=sql("SELECT COALESCE(SUM(l.qty*l.price),0) FROM shop_order o JOIN order_line l ON l.order_id=o.id WHERE o.paid AND o.status='completed'")
    shipping=sql("SELECT COALESCE(SUM(delivery),0) FROM shop_order WHERE paid AND status='completed'")
    assert f'Товары по оплаченным завершённым заказам: {expected} ₽' in report
    assert f'Доставка: {shipping} ₽' in report
    passed('T04', 'Отклонение остатка ниже резерва, оплата, отгрузка один раз, завершение и сверка сумм отчёта')

    add(buyer, 3)
    assert 'Заказ оформлен' in confirm(buyer, buyer.get(CART))
    cancelled = last_order()
    assert stock(3) == (10, 1)
    admin_action(admin, 'sales', 'state', id=cancelled, status='cancelled')
    assert stock(3) == (10, 0)
    passed('T05', 'Отмена освобождает резерв')

    sql('UPDATE catalog_offer SET stock_qty=1,reserved_qty=0 WHERE id=3')
    peers = [user('parallel-a'), user('parallel-b')]
    for peer in peers:
        add(peer, 3)
    pages = [peer.get(CART) for peer in peers]
    sync = threading.Barrier(2)
    def race(pair):
        sync.wait()
        return confirm(*pair)
    with concurrent.futures.ThreadPoolExecutor(2) as pool:
        results = list(pool.map(race, zip(peers, pages)))
    assert sum('Заказ оформлен' in html for html in results) == 1
    assert sum('Изменилось наличие' in html for html in results) == 1
    assert stock(3) == (1, 1)
    admin_action(admin, 'sales', 'state', id=last_order(), status='cancelled')
    passed('T06', 'Два одновременных запроса в параллельных клиентских потоках, один заказ на последний флакон')

    supplier_name = 'QA Lieferant ' + RUN
    admin_action(admin, 'supplies', 'supplier_create', name=supplier_name)
    supplier = int(sql(f"SELECT id FROM supplier WHERE name='{supplier_name}'"))
    admin_action(admin, 'supplies', 'supply_create', supplier=supplier, reference=RUN)
    supply = int(sql(f'SELECT MAX(id) FROM supply WHERE supplier_id={supplier}'))
    for offer in [1,2]:
        admin_action(admin, 'supplies','supply_line', id=supply, offer=offer, quantity=2, cost='100,50')
    previous = stock(1), stock(2)
    fault(2)
    try:
        path = ACCOUNT + '?tab=supplies'
        failed = admin.post(path, admin.get(path), 'supply_receive', id=supply)
        assert 'role="alert"' in failed
        assert (stock(1), stock(2)) == previous
        assert sql(f'SELECT received_at IS NULL FROM supply WHERE id={supply}') == '1'
    finally:
        sql(f'DROP TRIGGER qa_abort_{RUN}')
    for _ in range(2):
        admin_action(admin,'supplies','supply_receive', id=supply)
    assert (stock(1), stock(2)) == tuple((amount+2,reserve) for amount,reserve in previous)
    passed('T07', 'Сбой второй строки полностью откатил поставку, повторная приёмка зачислила остаток один раз')

    brand = 'Учебный бренд ' + RUN
    category = 'qa-' + RUN
    admin_action(admin,'catalog','brand',old='',name=brand)
    admin_action(admin,'catalog','category',code=category,title='Проверочная категория')
    admin_action(admin,'catalog','category',code=category,title='Ароматы проверки',rename='1')
    title = 'Проверочный аромат ' + RUN
    admin_action(admin,'catalog','product',id=0,name=title,brand=brand,family='древесные',
                 description='Проверка публикации.',tier0='Кедр, Бергамот')
    product = int(sql('SELECT MAX(id) FROM perfume'))
    assert title not in buyer.get('/')
    admin_action(admin,'catalog','offer',id=0,product=product,price='2000',volume='50',label='50 мл',
                 sku='QA-'+RUN,format='Флакон',concentration='Парфюмерная вода',stock=0)
    # Exercise the existing administrative image upload using a publicly served catalogue photo.
    image = admin.open(BASE+'/photo.php?id=4').read()
    boundary = 'myscent-' + RUN
    path = ACCOUNT + '?tab=catalog&edit=' + str(product)
    fields = dict(csrf=value(admin.get(path),'csrf'),action='product',id=product,name=title,brand=brand,
                  family='древесные',description='Описание после изменения.',tier0='Кедр, Бергамот',
                  active=1, **{'categories[]':category})
    parts = [f'--{boundary}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode()
             for k,v in fields.items()]
    parts += [f'--{boundary}\r\nContent-Disposition: form-data; name="photo"; filename="aroma.jpg"\r\n'
              f'Content-Type: image/jpeg\r\n\r\n'.encode(), image, f'\r\n--{boundary}--\r\n'.encode()]
    response = admin.request(path,b''.join(parts),{'Content-Type':'multipart/form-data; boundary='+boundary})
    assert response[0] == 200 and 'role="alert"' not in response[1], response[0]
    assert title in buyer.get('/?category='+category)
    assert 'Описание после изменения.' in buyer.get('/?aroma='+str(product))
    offer = int(sql(f'SELECT id FROM catalog_offer WHERE perfume_id={product}'))
    add(buyer,offer,422)
    admin_action(admin, 'supplies', 'supply_create', supplier=supplier, reference=RUN+'-new')
    supply = int(sql(f'SELECT MAX(id) FROM supply WHERE supplier_id={supplier}'))
    admin_action(admin,'supplies','supply_line',id=supply,offer=offer,quantity=3,cost='900')
    admin_action(admin,'supplies','supply_receive',id=supply)
    assert stock(offer) == (3,0)
    assert '2 000 ₽' in buyer.get('/?category='+category)
    passed('T10','Бренд, категория, черновик, фото, вариант, публикация и пополнение нового товара')

    product_page = buyer.get('/?aroma=4')
    buyer.post(ACCOUNT,product_page,'favorite',product=4,mode='add')
    buyer.post(ACCOUNT,product_page,'favorite',product=4,mode='add')
    assert buyer.get(ACCOUNT+'?tab=favorites').count('Ambragio')==1
    buyer.post(ACCOUNT,product_page,'review',product=4,rating=5,body='Проверка публикации отзыва '+RUN)
    assert RUN not in other.get('/?aroma=4')
    review = int(sql("SELECT MAX(id) FROM review"))
    admin_action(admin,'moderate','moderate',id=review,status='published')
    assert RUN in other.get('/?aroma=4')
    buyer.post(ACCOUNT,buyer.get('/?aroma=4'),'review',product=4,rating=4,body='Редактирование отзыва '+RUN)
    assert RUN not in other.get('/?aroma=4')
    passed('T11','Избранное без дублей, публикация отзыва только после модерации, повторная модерация при правке')

    profile = buyer.get(ACCOUNT)
    assert 'Имя после правки' in buyer.post(ACCOUNT,profile,'profile',name='Имя после правки',phone='79990001122')
    profile = buyer.get(ACCOUNT)
    parts = [f'--{boundary}\r\nContent-Disposition: form-data; name="csrf"\r\n\r\n{value(profile,"csrf")}\r\n'
             f'--{boundary}\r\nContent-Disposition: form-data; name="action"\r\n\r\navatar\r\n'
             f'--{boundary}\r\nContent-Disposition: form-data; name="avatar"; filename="aroma.jpg"\r\n'
             f'Content-Type: image/jpeg\r\n\r\n'.encode(), image, f'\r\n--{boundary}--\r\n'.encode()]
    assert '/avatar.php' in buyer.request(ACCOUNT,b''.join(parts),{'Content-Type':'multipart/form-data; boundary='+boundary})[1]
    assert buyer.open(BASE+'/avatar.php').headers.get_content_type()=='image/jpeg'
    assert other.request('/avatar.php')[0]==404
    buyer.post(ACCOUNT,buyer.get(ACCOUNT),'avatar_remove')
    assert buyer.request('/avatar.php')[0]==404
    buyer.post(ACCOUNT,buyer.get(ACCOUNT),'logout')
    assert 'Регистрация' in buyer.get(ACCOUNT)
    for _ in range(5):
        assert 'Проверьте адрес почты и пароль' in buyer.post(ACCOUNT,buyer.get(ACCOUNT),'login',
                                                email=f'customer-{RUN}@example.test',password='Неверный пароль')
    assert 'через 15 минут' in buyer.post(ACCOUNT,buyer.get(ACCOUNT),'login',
                                         email=f'customer-{RUN}@example.test',password='Test password only')
    passed('T13','Изменён профиль, аватар доступен владельцу и удаляется, выход и блокировка после 5 ошибок')

    for order_sort in ['price','price_desc','name','name_desc','date','date_desc']:
        assert 'data-name=' in admin.get('/?sort='+order_sort)
    assert 'Ambragio' in admin.get('/?q=ambragio&volume_ml%5B%5D=60&max=60000')
    conflict = admin.get('/?q=ambragio&volume_ml%5B%5D=100&max=60000')
    assert 'data-name="Puredistance Ambragio"' not in conflict
    assert 'data-name=' not in admin.get('/?q=nosuchperfume12345')
    passed('T14','Все режимы сортировки открываются, цена и объём сопоставлены одному варианту')

    assert f'Заказ №{order}' in admin.get(ACCOUNT+f'?tab=sales&id={order}')
    assert f'Заказ №{order}' not in admin.get(ACCOUNT+f'?tab=sales&id={order}&until=2000-01-01')
    admin_action(admin,'catalog','product',id=product,name=title,brand=brand,family='древесные',
                 description='Снятие с публикации.',tier0='Кедр')
    assert other.request('/?aroma='+str(product))[0]==404
    assert stock(offer)==(3,0)
    passed('T15','Поиск заказа по номеру и дате. Снятие товара с публикации сохраняет остаток')

    assert 'Оплата при получении' in admin.get('/?page=delivery')
    assert 'предоплаты' not in admin.get('/?page=delivery')
    assert int(sql('SELECT COUNT(*) FROM catalog_offer WHERE stock_qty < reserved_qty')) == 0
    passed('T08', 'Единые условия получения и оплаты, превышений резерва нет')


if __name__ == '__main__':
    main()

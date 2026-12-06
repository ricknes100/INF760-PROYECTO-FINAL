/*
   Licensed to the Apache Software Foundation (ASF) under one or more
   contributor license agreements.  See the NOTICE file distributed with
   this work for additional information regarding copyright ownership.
   The ASF licenses this file to You under the Apache License, Version 2.0
   (the "License"); you may not use this file except in compliance with
   the License.  You may obtain a copy of the License at

       http://www.apache.org/licenses/LICENSE-2.0

   Unless required by applicable law or agreed to in writing, software
   distributed under the License is distributed on an "AS IS" BASIS,
   WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
   See the License for the specific language governing permissions and
   limitations under the License.
*/
var showControllersOnly = false;
var seriesFilter = "";
var filtersOnlySampleSeries = true;

/*
 * Add header in statistics table to group metrics by category
 * format
 *
 */
function summaryTableHeader(header) {
    var newRow = header.insertRow(-1);
    newRow.className = "tablesorter-no-sort";
    var cell = document.createElement('th');
    cell.setAttribute("data-sorter", false);
    cell.colSpan = 1;
    cell.innerHTML = "Requests";
    newRow.appendChild(cell);

    cell = document.createElement('th');
    cell.setAttribute("data-sorter", false);
    cell.colSpan = 3;
    cell.innerHTML = "Executions";
    newRow.appendChild(cell);

    cell = document.createElement('th');
    cell.setAttribute("data-sorter", false);
    cell.colSpan = 7;
    cell.innerHTML = "Response Times (ms)";
    newRow.appendChild(cell);

    cell = document.createElement('th');
    cell.setAttribute("data-sorter", false);
    cell.colSpan = 1;
    cell.innerHTML = "Throughput";
    newRow.appendChild(cell);

    cell = document.createElement('th');
    cell.setAttribute("data-sorter", false);
    cell.colSpan = 2;
    cell.innerHTML = "Network (KB/sec)";
    newRow.appendChild(cell);
}

/*
 * Populates the table identified by id parameter with the specified data and
 * format
 *
 */
function createTable(table, info, formatter, defaultSorts, seriesIndex, headerCreator) {
    var tableRef = table[0];

    // Create header and populate it with data.titles array
    var header = tableRef.createTHead();

    // Call callback is available
    if(headerCreator) {
        headerCreator(header);
    }

    var newRow = header.insertRow(-1);
    for (var index = 0; index < info.titles.length; index++) {
        var cell = document.createElement('th');
        cell.innerHTML = info.titles[index];
        newRow.appendChild(cell);
    }

    var tBody;

    // Create overall body if defined
    if(info.overall){
        tBody = document.createElement('tbody');
        tBody.className = "tablesorter-no-sort";
        tableRef.appendChild(tBody);
        var newRow = tBody.insertRow(-1);
        var data = info.overall.data;
        for(var index=0;index < data.length; index++){
            var cell = newRow.insertCell(-1);
            cell.innerHTML = formatter ? formatter(index, data[index]): data[index];
        }
    }

    // Create regular body
    tBody = document.createElement('tbody');
    tableRef.appendChild(tBody);

    var regexp;
    if(seriesFilter) {
        regexp = new RegExp(seriesFilter, 'i');
    }
    // Populate body with data.items array
    for(var index=0; index < info.items.length; index++){
        var item = info.items[index];
        if((!regexp || filtersOnlySampleSeries && !info.supportsControllersDiscrimination || regexp.test(item.data[seriesIndex]))
                &&
                (!showControllersOnly || !info.supportsControllersDiscrimination || item.isController)){
            if(item.data.length > 0) {
                var newRow = tBody.insertRow(-1);
                for(var col=0; col < item.data.length; col++){
                    var cell = newRow.insertCell(-1);
                    cell.innerHTML = formatter ? formatter(col, item.data[col]) : item.data[col];
                }
            }
        }
    }

    // Add support of columns sort
    table.tablesorter({sortList : defaultSorts});
}

$(document).ready(function() {

    // Customize table sorter default options
    $.extend( $.tablesorter.defaults, {
        theme: 'blue',
        cssInfoBlock: "tablesorter-no-sort",
        widthFixed: true,
        widgets: ['zebra']
    });

    var data = {"OkPercent": 7.094117647058823, "KoPercent": 92.90588235294118};
    var dataset = [
        {
            "label" : "FAIL",
            "data" : data.KoPercent,
            "color" : "#FF6347"
        },
        {
            "label" : "PASS",
            "data" : data.OkPercent,
            "color" : "#9ACD32"
        }];
    $.plot($("#flot-requests-summary"), dataset, {
        series : {
            pie : {
                show : true,
                radius : 1,
                label : {
                    show : true,
                    radius : 3 / 4,
                    formatter : function(label, series) {
                        return '<div style="font-size:8pt;text-align:center;padding:2px;color:white;">'
                            + label
                            + '<br/>'
                            + Math.round10(series.percent, -2)
                            + '%</div>';
                    },
                    background : {
                        opacity : 0.5,
                        color : '#000'
                    }
                }
            }
        },
        legend : {
            show : true
        }
    });

    // Creates APDEX table
    createTable($("#apdexTable"), {"supportsControllersDiscrimination": true, "overall": {"data": [0.002411764705882353, 500, 1500, "Total"], "isController": false}, "titles": ["Apdex", "T (Toleration threshold)", "F (Frustration threshold)", "Label"], "items": [{"data": [4.0E-4, 500, 1500, "GET /dashboard"], "isController": false}, {"data": [0.0014, 500, 1500, "GET /my-line"], "isController": false}, {"data": [0.0032, 500, 1500, "GET /my-account"], "isController": false}, {"data": [0.015, 500, 1500, "00 GET /login (CSRF)"], "isController": false}, {"data": [0.001, 500, 1500, "01 POST /login"], "isController": false}]}, function(index, item){
        switch(index){
            case 0:
                item = item.toFixed(3);
                break;
            case 1:
            case 2:
                item = formatDuration(item);
                break;
        }
        return item;
    }, [[0, 0]], 3);

    // Create statistics table
    createTable($("#statisticsTable"), {"supportsControllersDiscrimination": true, "overall": {"data": ["Total", 8500, 7897, 92.90588235294118, 2523.517764705886, 0, 27744, 1.0, 10966.800000000001, 13848.75, 24961.85, 54.67960965191604, 301.80982848896116, 10.388993909254364], "isController": false}, "titles": ["Label", "#Samples", "FAIL", "Error %", "Average", "Min", "Max", "Median", "90th pct", "95th pct", "99th pct", "Transactions/s", "Received", "Sent"], "items": [{"data": ["GET /dashboard", 2500, 2393, 95.72, 2198.8928000000005, 0, 27608, 1.0, 10353.100000000006, 13597.699999999999, 24809.09999999998, 16.58880985242595, 74.19240230435157, 2.8814179513317497], "isController": false}, {"data": ["GET /my-line", 2500, 2398, 95.92, 2337.8319999999962, 0, 27703, 1.0, 10600.9, 13595.799999999985, 23660.21999999983, 17.716423833550653, 79.66502782364363, 3.505388228853677], "isController": false}, {"data": ["GET /my-account", 2500, 2379, 95.16, 2462.4436, 0, 27744, 1.0, 10828.000000000004, 13563.8, 22920.59999999997, 17.699866897000934, 82.7078688962009, 3.9322121094524367], "isController": false}, {"data": ["00 GET /login (CSRF)", 500, 285, 57.0, 5900.884000000003, 0, 27512, 2.0, 19081.900000000012, 23002.499999999996, 27359.74, 10.123506782749544, 234.46071367559222, 0.9777488484511034], "isController": false}, {"data": ["01 POST /login", 500, 442, 88.4, 2003.0760000000007, 0, 27118, 1.0, 7168.100000000017, 20624.59999999999, 25945.700000000004, 8.760863470703672, 21.58416671047098, 1.4436773669662881], "isController": false}]}, function(index, item){
        switch(index){
            // Errors pct
            case 3:
                item = item.toFixed(2) + '%';
                break;
            // Mean
            case 4:
            // Mean
            case 7:
            // Median
            case 8:
            // Percentile 1
            case 9:
            // Percentile 2
            case 10:
            // Percentile 3
            case 11:
            // Throughput
            case 12:
            // Kbytes/s
            case 13:
            // Sent Kbytes/s
                item = item.toFixed(2);
                break;
        }
        return item;
    }, [[0, 0]], 0, summaryTableHeader);

    // Create error table
    createTable($("#errorsTable"), {"supportsControllersDiscrimination": false, "titles": ["Type of error", "Number of errors", "% in errors", "% in all samples"], "items": [{"data": ["Test failed: code expected to equal /\\n\\n****** received  : [[[302]]]\\n\\n****** comparison: [[[200]]]\\n\\n/", 1337, 16.930479929086996, 15.729411764705882], "isController": false}, {"data": ["Non HTTP response code: org.apache.http.conn.HttpHostConnectException/Non HTTP response message: Connect to 127.0.0.1:8765 [/127.0.0.1] failed: Connection refused: getsockopt", 6559, 83.05685703431683, 77.16470588235295], "isController": false}, {"data": ["419/unknown status", 1, 0.012663036596175762, 0.011764705882352941], "isController": false}]}, function(index, item){
        switch(index){
            case 2:
            case 3:
                item = item.toFixed(2) + '%';
                break;
        }
        return item;
    }, [[1, 1]]);

        // Create top5 errors by sampler
    createTable($("#top5ErrorsBySamplerTable"), {"supportsControllersDiscrimination": false, "overall": {"data": ["Total", 8500, 7897, "Non HTTP response code: org.apache.http.conn.HttpHostConnectException/Non HTTP response message: Connect to 127.0.0.1:8765 [/127.0.0.1] failed: Connection refused: getsockopt", 6559, "Test failed: code expected to equal /\\n\\n****** received  : [[[302]]]\\n\\n****** comparison: [[[200]]]\\n\\n/", 1337, "419/unknown status", 1, "", "", "", ""], "isController": false}, "titles": ["Sample", "#Samples", "#Errors", "Error", "#Errors", "Error", "#Errors", "Error", "#Errors", "Error", "#Errors", "Error", "#Errors"], "items": [{"data": ["GET /dashboard", 2500, 2393, "Non HTTP response code: org.apache.http.conn.HttpHostConnectException/Non HTTP response message: Connect to 127.0.0.1:8765 [/127.0.0.1] failed: Connection refused: getsockopt", 2011, "Test failed: code expected to equal /\\n\\n****** received  : [[[302]]]\\n\\n****** comparison: [[[200]]]\\n\\n/", 382, "", "", "", "", "", ""], "isController": false}, {"data": ["GET /my-line", 2500, 2398, "Non HTTP response code: org.apache.http.conn.HttpHostConnectException/Non HTTP response message: Connect to 127.0.0.1:8765 [/127.0.0.1] failed: Connection refused: getsockopt", 1946, "Test failed: code expected to equal /\\n\\n****** received  : [[[302]]]\\n\\n****** comparison: [[[200]]]\\n\\n/", 452, "", "", "", "", "", ""], "isController": false}, {"data": ["GET /my-account", 2500, 2379, "Non HTTP response code: org.apache.http.conn.HttpHostConnectException/Non HTTP response message: Connect to 127.0.0.1:8765 [/127.0.0.1] failed: Connection refused: getsockopt", 1876, "Test failed: code expected to equal /\\n\\n****** received  : [[[302]]]\\n\\n****** comparison: [[[200]]]\\n\\n/", 503, "", "", "", "", "", ""], "isController": false}, {"data": ["00 GET /login (CSRF)", 500, 285, "Non HTTP response code: org.apache.http.conn.HttpHostConnectException/Non HTTP response message: Connect to 127.0.0.1:8765 [/127.0.0.1] failed: Connection refused: getsockopt", 285, "", "", "", "", "", "", "", ""], "isController": false}, {"data": ["01 POST /login", 500, 442, "Non HTTP response code: org.apache.http.conn.HttpHostConnectException/Non HTTP response message: Connect to 127.0.0.1:8765 [/127.0.0.1] failed: Connection refused: getsockopt", 441, "419/unknown status", 1, "", "", "", "", "", ""], "isController": false}]}, function(index, item){
        return item;
    }, [[0, 0]], 0);

});
